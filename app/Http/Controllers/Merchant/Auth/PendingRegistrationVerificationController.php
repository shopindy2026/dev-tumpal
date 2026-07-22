<?php

namespace App\Http\Controllers\Merchant\Auth;

use App\Http\Controllers\Controller;
use App\Services\PendingMerchantRegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PendingRegistrationVerificationController extends Controller
{
    public function verify(
        Request $request,
        PendingMerchantRegistrationService $pendingRegistrationService,
    ): RedirectResponse {
        $validated = $request->validate([
            'pending_token' => ['required', 'uuid'],
            'verification_code' => ['required', 'digits:6'],
        ]);

        $result = $pendingRegistrationService->verify(
            $request,
            (string) $validated['pending_token'],
            (string) $validated['verification_code'],
        );

        Auth::login($result['user']);
        $request->session()->regenerate();

        return redirect('/admin/create-store')
            ->with('status', 'Email berhasil diverifikasi. Lanjutkan pembuatan toko Anda.');
    }

    public function resend(
        Request $request,
        PendingMerchantRegistrationService $pendingRegistrationService,
    ): RedirectResponse {
        $validated = $request->validate([
            'pending_token' => ['required', 'uuid'],
        ]);

        $pendingRegistrationService->resend((string) $validated['pending_token']);

        return redirect('/merchant/register')
            ->with('status', 'Kode verifikasi baru telah dikirim.');
    }

    public function cancel(
        Request $request,
        PendingMerchantRegistrationService $pendingRegistrationService,
    ): RedirectResponse {
        $validated = $request->validate([
            'pending_token' => ['required', 'uuid'],
            'intent' => ['nullable', 'in:cancel,change_email'],
        ]);

        $pendingRegistrationService->cancel($request, (string) $validated['pending_token']);

        return redirect('/merchant/register')->with(
            'status',
            ($validated['intent'] ?? 'cancel') === 'change_email'
                ? 'Pendaftaran sebelumnya dibatalkan. Masukkan email baru.'
                : 'Pendaftaran telah dibatalkan dan data sementara dihapus.',
        );
    }
}
