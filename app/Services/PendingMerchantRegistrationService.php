<?php

namespace App\Services;

use App\Models\PendingMerchantRegistration;
use App\Models\User;
use App\Services\PlatformEmail\PlatformEmailService;
use App\Support\MerchantRegistrationHandoff;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PendingMerchantRegistrationService
{
    public const PUBLIC_TOKEN_SESSION_KEY = 'merchant_registration.pending_token';

    public const OWNER_TOKEN_SESSION_KEY = 'merchant_registration.owner_token';

    public const CODE_LIFETIME_MINUTES = 10;

    public const PENDING_LIFETIME_MINUTES = 30;

    public const RESEND_COOLDOWN_SECONDS = 60;

    public const MAX_CODE_ATTEMPTS = 5;

    public const MAX_RESENDS = 3;

    public function __construct(
        private readonly PlatformEmailService $platformEmailService,
    ) {}

    /**
     * @param  array{name:string,store:string,email:string,password:string}  $validated
     * @return array{pending:PendingMerchantRegistration,created:bool}
     */
    public function begin(Request $request, array $validated): array
    {
        $email = strtolower(trim($validated['email']));
        $this->deleteExpiredForEmail($email);

        $existing = PendingMerchantRegistration::query()
            ->where('email', $email)
            ->where('expires_at', '>', now())
            ->first();

        if ($existing instanceof PendingMerchantRegistration) {
            $request->session()->put(self::PUBLIC_TOKEN_SESSION_KEY, $existing->public_token);

            return ['pending' => $existing, 'created' => false];
        }

        $verificationCode = $this->generateCode();
        $ownerToken = Str::random(64);
        $now = now();

        $pending = PendingMerchantRegistration::query()->create([
            'public_token' => (string) Str::uuid(),
            'email' => $email,
            'name' => trim($validated['name']),
            'store_name' => trim($validated['store']),
            'password_hash' => Hash::make($validated['password']),
            'verification_code_hash' => Hash::make($verificationCode),
            'owner_token_hash' => hash('sha256', $ownerToken),
            'attempt_count' => 0,
            'resend_count' => 0,
            'verification_code_expires_at' => $now->copy()->addMinutes(self::CODE_LIFETIME_MINUTES),
            'last_code_sent_at' => $now,
            'terms_accepted_at' => $now,
            'expires_at' => $now->copy()->addMinutes(self::PENDING_LIFETIME_MINUTES),
        ]);

        try {
            $this->platformEmailService->sendPendingMerchantRegistrationCode($pending, $verificationCode);
        } catch (\Throwable $exception) {
            $pending->delete();
            report($exception);

            throw ValidationException::withMessages([
                'email' => 'Kode verifikasi belum dapat dikirim. Silakan coba lagi.',
            ]);
        }

        $request->session()->put([
            self::PUBLIC_TOKEN_SESSION_KEY => $pending->public_token,
            self::OWNER_TOKEN_SESSION_KEY => $ownerToken,
        ]);

        return ['pending' => $pending, 'created' => true];
    }

    public function pendingForRequest(Request $request): ?PendingMerchantRegistration
    {
        $token = (string) $request->session()->get(self::PUBLIC_TOKEN_SESSION_KEY, '');

        if ($token === '') {
            return null;
        }

        $pending = PendingMerchantRegistration::query()
            ->where('public_token', $token)
            ->where('expires_at', '>', now())
            ->first();

        if (! $pending instanceof PendingMerchantRegistration) {
            $this->forgetSession($request);

            return null;
        }

        return $pending;
    }

    /**
     * @return array{user:User,store_name:string}
     */
    public function verify(Request $request, string $publicToken, string $code): array
    {
        $result = DB::transaction(function () use ($publicToken, $code): array {
            $pending = PendingMerchantRegistration::query()
                ->where('public_token', $publicToken)
                ->lockForUpdate()
                ->first();

            if (! $pending instanceof PendingMerchantRegistration || $pending->expires_at->isPast()) {
                return ['error' => 'Pendaftaran ini telah kedaluwarsa. Silakan daftar kembali.'];
            }

            if ($pending->attempt_count >= self::MAX_CODE_ATTEMPTS) {
                return ['error' => 'Terlalu banyak percobaan kode. Kirim ulang kode untuk mencoba lagi.'];
            }

            if ($pending->verification_code_expires_at->isPast()) {
                return ['error' => 'Kode verifikasi telah kedaluwarsa. Silakan kirim ulang kode.'];
            }

            if (! Hash::check($code, $pending->verification_code_hash)) {
                $pending->increment('attempt_count');

                return ['error' => 'Kode verifikasi tidak valid.'];
            }

            if (User::query()->where('email', $pending->email)->exists()) {
                return ['error' => 'Email ini sudah digunakan. Silakan masuk ke akun Anda.'];
            }

            $user = User::query()->make([
                'name' => $pending->name,
                'email' => $pending->email,
                'password' => $pending->password_hash,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $storeName = $pending->store_name;
            $pending->delete();

            return ['user' => $user, 'store_name' => $storeName];
        });

        if (isset($result['error'])) {
            throw ValidationException::withMessages([
                'verification_code' => $result['error'],
            ]);
        }

        $request->session()->forget([
            self::PUBLIC_TOKEN_SESSION_KEY,
            self::OWNER_TOKEN_SESSION_KEY,
        ]);
        $request->session()->put(MerchantRegistrationHandoff::STORE_NAME_SESSION_KEY, $result['store_name']);

        return $result;
    }

    public function resend(string $publicToken): PendingMerchantRegistration
    {
        return DB::transaction(function () use ($publicToken): PendingMerchantRegistration {
            $pending = PendingMerchantRegistration::query()
                ->where('public_token', $publicToken)
                ->lockForUpdate()
                ->first();

            if (! $pending instanceof PendingMerchantRegistration || $pending->expires_at->isPast()) {
                throw ValidationException::withMessages([
                    'verification_code' => 'Pendaftaran ini telah kedaluwarsa. Silakan daftar kembali.',
                ]);
            }

            $resendAvailableAt = $pending->last_code_sent_at->copy()->addSeconds(self::RESEND_COOLDOWN_SECONDS);
            $retryAfter = $resendAvailableAt->getTimestamp() - now()->getTimestamp();

            if ($retryAfter > 0) {
                throw ValidationException::withMessages([
                    'verification_code' => sprintf('Tunggu %d detik sebelum mengirim ulang kode.', $retryAfter),
                ]);
            }

            if ($pending->resend_count >= self::MAX_RESENDS) {
                throw ValidationException::withMessages([
                    'verification_code' => 'Batas kirim ulang kode telah tercapai. Silakan coba lagi nanti.',
                ]);
            }

            $verificationCode = $this->generateCode();

            try {
                $this->platformEmailService->sendPendingMerchantRegistrationCode($pending, $verificationCode);
            } catch (\Throwable $exception) {
                report($exception);

                throw ValidationException::withMessages([
                    'verification_code' => 'Kode verifikasi belum dapat dikirim. Silakan coba lagi.',
                ]);
            }

            $pending->forceFill([
                'verification_code_hash' => Hash::make($verificationCode),
                'verification_code_expires_at' => now()->addMinutes(self::CODE_LIFETIME_MINUTES),
                'last_code_sent_at' => now(),
                'attempt_count' => 0,
                'resend_count' => $pending->resend_count + 1,
            ])->save();

            return $pending->refresh();
        });
    }

    public function cancel(Request $request, string $publicToken): void
    {
        $pending = PendingMerchantRegistration::query()
            ->where('public_token', $publicToken)
            ->firstOrFail();

        $ownerToken = (string) $request->session()->get(self::OWNER_TOKEN_SESSION_KEY, '');

        abort_unless(
            $ownerToken !== '' && hash_equals($pending->owner_token_hash, hash('sha256', $ownerToken)),
            403,
        );

        $pending->delete();
        $this->forgetSession($request);
    }

    /**
     * @return array{token:string,maskedEmail:string,expiresAt:string,codeExpiresAt:string,resendAvailableAt:string,canCancel:bool}
     */
    public function presentation(Request $request, PendingMerchantRegistration $pending): array
    {
        $ownerToken = (string) $request->session()->get(self::OWNER_TOKEN_SESSION_KEY, '');

        return [
            'token' => $pending->public_token,
            'maskedEmail' => $this->maskEmail($pending->email),
            'expiresAt' => $pending->expires_at->toIso8601String(),
            'codeExpiresAt' => $pending->verification_code_expires_at->toIso8601String(),
            'resendAvailableAt' => $pending->last_code_sent_at
                ->copy()
                ->addSeconds(self::RESEND_COOLDOWN_SECONDS)
                ->toIso8601String(),
            'canCancel' => $ownerToken !== ''
                && hash_equals($pending->owner_token_hash, hash('sha256', $ownerToken)),
        ];
    }

    public function pruneExpired(): int
    {
        return PendingMerchantRegistration::query()
            ->where('expires_at', '<=', now())
            ->delete();
    }

    private function deleteExpiredForEmail(string $email): void
    {
        PendingMerchantRegistration::query()
            ->where('email', $email)
            ->where('expires_at', '<=', now())
            ->delete();
    }

    private function forgetSession(Request $request): void
    {
        $request->session()->forget([
            self::PUBLIC_TOKEN_SESSION_KEY,
            self::OWNER_TOKEN_SESSION_KEY,
        ]);
    }

    private function generateCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $visible = mb_substr($local, 0, min(2, mb_strlen($local)));

        return $visible.str_repeat('*', max(3, mb_strlen($local) - mb_strlen($visible))).'@'.$domain;
    }
}
