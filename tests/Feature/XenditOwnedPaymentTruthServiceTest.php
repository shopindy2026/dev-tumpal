<?php

namespace Tests\Feature;

use App\Models\PaymentProviderAccount;
use App\Services\XenditOwnedPaymentTruthService;
use Tests\TestCase;

class XenditOwnedPaymentTruthServiceTest extends TestCase
{
    public function test_it_builds_consistent_display_name_truth_and_method_summaries(): void
    {
        config()->set('services.xendit.master_display_name', 'Shopindy Master');

        $service = app(XenditOwnedPaymentTruthService::class);
        $paymentMethods = $service->paymentMethods(true);
        $summaries = $service->paymentMethodSummaries($paymentMethods);
        $displayNameTruth = $service->displayNameTruth();

        $this->assertSame('Shopindy Master', $service->masterDisplayName());
        $this->assertSame('Shopindy Master', $displayNameTruth['masterName']);
        $this->assertSame(
            ['Virtual Accounts', 'Direct Debit', 'E-wallets', 'QR Codes'],
            collect($paymentMethods)->pluck('label')->all(),
        );
        $this->assertSame('Virtual Accounts, Direct Debit, E-wallets, QR Codes', $summaries['supported']);
        $this->assertSame('Virtual Accounts, Direct Debit, E-wallets, QR Codes', $summaries['enabled']);
    }

    public function test_it_projects_payment_account_truth_for_owned_read_models(): void
    {
        $service = app(XenditOwnedPaymentTruthService::class);
        $providerAccount = new PaymentProviderAccount([
            'provider_account_id' => 'subacct-merchant-1',
            'business_name' => 'Tokoku Commerce',
            'business_email' => 'payments@tokoku.test',
            'verification_status' => PaymentProviderAccount::VERIFICATION_PENDING_REVIEW,
            'capabilities_status' => PaymentProviderAccount::CAPABILITIES_LIMITED,
            'webhook_status' => PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED,
        ]);

        $truth = $service->paymentAccountTruth($providerAccount);

        $this->assertSame('Owned', $truth['subaccountType']);
        $this->assertSame('subacct-merchant-1', $truth['subaccountId']);
        $this->assertSame('Tokoku Commerce', $truth['businessName']);
        $this->assertSame('payments@tokoku.test', $truth['businessEmail']);
        $this->assertSame('Pending Review', $truth['verificationStatus']);
        $this->assertSame('Limited', $truth['capabilitiesStatus']);
        $this->assertSame('Platform Managed', $truth['webhookMode']);
    }
}
