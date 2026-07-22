<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionInvoice;
use App\Services\CreateSubscriptionInvoicePaymentLinkService;
use App\Services\CreateSubscriptionPrepayOrderService;
use App\Services\MerchantBillingLifecycleService;
use App\Services\SystemSettingsService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BillingController extends Controller
{
    public function refresh(Request $request, AdminStoreResolver $adminStoreResolver, MerchantBillingLifecycleService $merchantBillingLifecycleService): RedirectResponse
    {
        $store = $adminStoreResolver->resolve($request->user());

        if ($store === null) {
            return redirect()->route('admin.create-store');
        }

        $merchantBillingLifecycleService->syncForStore($store);

        return back()->with('status', 'Billing status refreshed.');
    }

    public function payInvoice(
        Request $request,
        int $invoice,
        AdminStoreResolver $adminStoreResolver,
        CreateSubscriptionInvoicePaymentLinkService $createSubscriptionInvoicePaymentLinkService,
    ): RedirectResponse {
        $store = $adminStoreResolver->resolve($request->user());

        if ($store === null) {
            return redirect()->route('admin.create-store');
        }

        $invoiceRecord = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->whereKey($invoice)
            ->firstOrFail();

        if (! $invoiceRecord->isPayable()) {
            return redirect()->to('/admin/billing/invoices/'.$invoiceRecord->id)->with('status', 'This invoice is no longer payable.');
        }

        $invoiceRecord = $createSubscriptionInvoicePaymentLinkService->ensure($invoiceRecord);

        return redirect()->away((string) $invoiceRecord->payment_link_url);
    }

    public function prepay(
        Request $request,
        AdminStoreResolver $adminStoreResolver,
        CreateSubscriptionPrepayOrderService $createSubscriptionPrepayOrderService,
        SystemSettingsService $systemSettingsService,
    ): RedirectResponse {
        $store = $adminStoreResolver->resolve($request->user());

        if ($store === null) {
            return redirect()->route('admin.create-store');
        }

        $validated = $request->validate([
            'months' => ['required', Rule::in($systemSettingsService->allowedPrepayMonths())],
        ]);

        $invoice = $createSubscriptionPrepayOrderService->create($store, (int) $validated['months']);

        return redirect()->away((string) $invoice->payment_link_url);
    }
}
