<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\MerchantPaymentOnboardingDocument;
use App\Models\MerchantPaymentPlatformReview;
use App\Services\MerchantPaymentPlatformReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PlatformPaymentKycReviewController extends Controller
{
    public function approve(
        Request $request,
        MerchantPaymentPlatformReview $review,
        MerchantPaymentPlatformReviewService $merchantPaymentPlatformReviewService,
    ): RedirectResponse {
        $review->loadMissing('paymentProviderAccount');

        $merchantPaymentPlatformReviewService->approve(
            $review,
            $review->paymentProviderAccount,
            $request->user(),
        );

        return redirect()
            ->to('/platform/payment-kyc-reviews/'.$review->id)
            ->with('status', 'Payment KYC approved.');
    }

    public function reject(
        Request $request,
        MerchantPaymentPlatformReview $review,
        MerchantPaymentPlatformReviewService $merchantPaymentPlatformReviewService,
    ): RedirectResponse {
        $validated = $request->validate([
            'rejection_note' => ['required', 'string', 'max:2000'],
        ]);

        $merchantPaymentPlatformReviewService->reject(
            $review,
            (string) $validated['rejection_note'],
            $request->user(),
        );

        return redirect()
            ->to('/platform/payment-kyc-reviews/'.$review->id)
            ->with('status', 'Payment KYC rejected.');
    }

    public function showDocument(MerchantPaymentOnboardingDocument $document): StreamedResponse
    {
        abort_unless(
            in_array($document->document_type, [
                MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO,
                MerchantPaymentOnboardingDocument::TYPE_KTP_SELFIE_PHOTO,
            ], true),
            404,
        );

        abort_unless(filled($document->storage_path), 404);

        return Storage::disk($document->storage_disk ?: config('filesystems.default', 'local'))
            ->response(
                $document->storage_path,
                basename((string) $document->storage_path),
                ['Content-Disposition' => 'inline; filename="'.basename((string) $document->storage_path).'"'],
            );
    }
}
