<?php

use App\Models\PaymentProviderAccount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columnDefinitions = [
            'business_name' => fn (Blueprint $table) => $table->string('business_name')->nullable()->after('provider_account_id'),
            'business_email' => fn (Blueprint $table) => $table->string('business_email')->nullable()->after('business_name'),
            'capabilities_status' => fn (Blueprint $table) => $table->string('capabilities_status', 40)->default('pending')->after('verification_status'),
        ];

        foreach ($columnDefinitions as $column => $definition) {
            if (Schema::hasColumn('payment_provider_accounts', $column)) {
                continue;
            }

            Schema::table('payment_provider_accounts', function (Blueprint $table) use ($definition): void {
                $definition($table);
            });
        }

        DB::table('payment_provider_accounts')
            ->orderBy('id')
            ->get()
            ->each(function (object $row): void {
                $metadata = json_decode($row->metadata_json ?? 'null', true) ?: [];
                $payload = json_decode($row->provider_status_payload_json ?? 'null', true) ?: [];
                $businessName = DB::table('merchant_payment_onboarding_profiles')
                    ->where('payment_provider_account_id', $row->id)
                    ->value('business_name');
                $businessEmail = DB::table('merchant_payment_onboarding_profiles')
                    ->where('payment_provider_account_id', $row->id)
                    ->value('business_email');

                $providerStatus = (string) ($row->provider_status ?? PaymentProviderAccount::PROVIDER_UNKNOWN);
                $verificationStatus = (string) ($row->verification_status ?? PaymentProviderAccount::VERIFICATION_NOT_STARTED);
                $paymentsEnabled = (bool) $row->payments_enabled;
                $capabilitiesStatus = match (true) {
                    $paymentsEnabled => PaymentProviderAccount::CAPABILITIES_ACTIVE,
                    in_array($providerStatus, [PaymentProviderAccount::PROVIDER_REJECTED, PaymentProviderAccount::PROVIDER_SUSPENDED], true) => PaymentProviderAccount::CAPABILITIES_RESTRICTED,
                    $verificationStatus === PaymentProviderAccount::VERIFICATION_VERIFIED => PaymentProviderAccount::CAPABILITIES_LIMITED,
                    default => PaymentProviderAccount::CAPABILITIES_PENDING,
                };

                DB::table('payment_provider_accounts')
                    ->where('id', $row->id)
                    ->update([
                        'provider_account_type' => PaymentProviderAccount::ACCOUNT_TYPE_OWNED,
                        'provider_verification_method' => PaymentProviderAccount::VERIFICATION_METHOD_PLATFORM_MANAGED,
                        'requires_provider_handoff' => false,
                        'handoff_url' => null,
                        'business_name' => $businessName
                            ?: data_get($payload, 'public_profile.business_name')
                            ?: data_get($metadata, 'submitted_business_name'),
                        'business_email' => $businessEmail
                            ?: data_get($payload, 'email')
                            ?: data_get($metadata, 'submitted_email'),
                        'capabilities_status' => $capabilitiesStatus,
                        'webhook_status' => in_array((string) ($row->webhook_status ?? ''), [
                            PaymentProviderAccount::WEBHOOK_STATUS_UNKNOWN,
                            PaymentProviderAccount::WEBHOOK_STATUS_PENDING,
                            '',
                        ], true)
                            ? PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED
                            : $row->webhook_status,
                    ]);
            });

        if (Schema::hasTable('payment_provider_account_requirements')) {
            DB::table('payment_provider_account_requirements')
                ->where('requirement_code', 'managed_webhook_readiness')
                ->update([
                    'requirement_code' => 'platform_webhook_readiness',
                    'merchant_label' => 'Platform webhook readiness',
                ]);

            DB::table('payment_provider_account_requirements')
                ->where('requirement_code', 'provider_handoff')
                ->whereNull('resolved_at')
                ->update([
                    'resolved_at' => now(),
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payment_provider_account_requirements')) {
            DB::table('payment_provider_account_requirements')
                ->where('requirement_code', 'platform_webhook_readiness')
                ->update([
                    'requirement_code' => 'managed_webhook_readiness',
                    'merchant_label' => 'Provider connection readiness',
                ]);
        }

        foreach (['business_email', 'business_name', 'capabilities_status'] as $column) {
            if (! Schema::hasColumn('payment_provider_accounts', $column)) {
                continue;
            }

            Schema::table('payment_provider_accounts', function (Blueprint $table) use ($column): void {
                $table->dropColumn($column);
            });
        }
    }
};
