<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\SubscriptionInvoice;
use App\Services\MerchantBillingLifecycleService;
use App\Services\RecoverSubscriptionInvoicePaymentFromXenditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class PlatformBillingInvoiceController extends Controller
{
    public function checkXendit(
        Request $request,
        Store $store,
        int $invoice,
        RecoverSubscriptionInvoicePaymentFromXenditService $recoverSubscriptionInvoicePaymentFromXenditService,
        MerchantBillingLifecycleService $merchantBillingLifecycleService,
    ): RedirectResponse {
        $invoiceRecord = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->whereKey($invoice)
            ->firstOrFail();

        try {
            $recoverSubscriptionInvoicePaymentFromXenditService->recover(
                $invoiceRecord,
                $request->user()?->id,
            );
        } catch (RuntimeException $exception) {
            return redirect()
                ->to('/platform/stores/'.$store->id)
                ->withErrors(['billing_recovery' => $exception->getMessage()]);
        }

        $merchantBillingLifecycleService->syncForStore($store->fresh());

        return redirect()
            ->to('/platform/stores/'.$store->id)
            ->with('status', 'Billing invoice recovered from Xendit paid status.');
    }
}
