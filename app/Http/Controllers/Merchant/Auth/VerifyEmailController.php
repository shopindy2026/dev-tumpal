<?php

namespace App\Http\Controllers\Merchant\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\MerchantAuthRedirector;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VerifyEmailController extends Controller
{
    public function __invoke(Request $request, int $id, string $hash): RedirectResponse
    {
        $merchant = User::query()->findOrFail($id);
        $currentUser = $request->user();

        if ($currentUser !== null && (int) $currentUser->getKey() !== (int) $merchant->getKey()) {
            abort(403);
        }

        if (! hash_equals((string) $hash, sha1($merchant->getEmailForVerification()))) {
            abort(403);
        }

        if (! $merchant->hasVerifiedEmail() && $merchant->markEmailAsVerified()) {
            event(new Verified($merchant));
        }

        if ($currentUser !== null) {
            return redirect()
                ->to(MerchantAuthRedirector::destinationFor($merchant))
                ->with('status', 'Your email address has been verified.');
        }

        return redirect('/merchant/login')
            ->with('status', 'Your email address has been verified. Sign in to continue.');
    }
}
