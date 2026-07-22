<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columnDefinitions = [
            'provider_account_type' => fn (Blueprint $table) => $table->string('provider_account_type', 40)->default('managed')->after('provider_account_id'),
            'onboarding_status' => fn (Blueprint $table) => $table->string('onboarding_status', 40)->default('not_started')->after('status'),
            'provider_status' => fn (Blueprint $table) => $table->string('provider_status', 40)->default('unknown')->after('onboarding_status'),
            'verification_status' => fn (Blueprint $table) => $table->string('verification_status', 40)->default('not_started')->after('provider_status'),
            'payments_enabled' => fn (Blueprint $table) => $table->boolean('payments_enabled')->default(false)->after('verification_status'),
            'payouts_enabled' => fn (Blueprint $table) => $table->boolean('payouts_enabled')->default(false)->after('payments_enabled'),
            'account_holder_id' => fn (Blueprint $table) => $table->string('account_holder_id', 120)->nullable()->after('payouts_enabled'),
            'submitted_at' => fn (Blueprint $table) => $table->timestamp('submitted_at')->nullable()->after('account_holder_id'),
            'registered_at' => fn (Blueprint $table) => $table->timestamp('registered_at')->nullable()->after('submitted_at'),
            'activated_at' => fn (Blueprint $table) => $table->timestamp('activated_at')->nullable()->after('registered_at'),
            'disabled_at' => fn (Blueprint $table) => $table->timestamp('disabled_at')->nullable()->after('activated_at'),
            'last_provider_sync_at' => fn (Blueprint $table) => $table->timestamp('last_provider_sync_at')->nullable()->after('disabled_at'),
            'needs_action_reason' => fn (Blueprint $table) => $table->text('needs_action_reason')->nullable()->after('last_provider_sync_at'),
            'rejection_reason' => fn (Blueprint $table) => $table->text('rejection_reason')->nullable()->after('needs_action_reason'),
            'missing_requirements_json' => fn (Blueprint $table) => $table->json('missing_requirements_json')->nullable()->after('rejection_reason'),
            'provider_status_payload_json' => fn (Blueprint $table) => $table->json('provider_status_payload_json')->nullable()->after('missing_requirements_json'),
        ];

        foreach ($columnDefinitions as $column => $definition) {
            if (Schema::hasColumn('payment_provider_accounts', $column)) {
                continue;
            }

            Schema::table('payment_provider_accounts', function (Blueprint $table) use ($definition): void {
                $definition($table);
            });
        }

        if (! Schema::hasTable('merchant_payment_onboarding_profiles')) {
            Schema::create('merchant_payment_onboarding_profiles', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('store_id');
                $table->unsignedBigInteger('payment_provider_account_id');
                $table->string('entity_type', 40)->nullable();
                $table->string('business_name')->nullable();
                $table->string('legal_business_name')->nullable();
                $table->string('business_email')->nullable();
                $table->string('business_phone')->nullable();
                $table->text('business_description')->nullable();
                $table->string('industry_category')->nullable();
                $table->string('country_of_incorporation', 8)->nullable();
                $table->date('registration_date')->nullable();
                $table->string('registration_number')->nullable();
                $table->string('tax_identification_number')->nullable();
                $table->string('website_url')->nullable();
                $table->string('address_line1')->nullable();
                $table->string('address_line2')->nullable();
                $table->string('city')->nullable();
                $table->string('province')->nullable();
                $table->string('postal_code')->nullable();
                $table->string('country_code', 8)->nullable();
                $table->string('status', 40)->default('not_started');
                $table->timestamp('submitted_at')->nullable();
                $table->unsignedBigInteger('last_updated_by_user_id')->nullable();
                $table->timestamps();

                $table->unique('payment_provider_account_id', 'mpop_provider_unique');
                $table->index('store_id', 'mpop_store_idx');
                $table->foreign('store_id', 'mpop_store_fk')->references('id')->on('stores')->cascadeOnDelete();
                $table->foreign('payment_provider_account_id', 'mpop_provider_fk')->references('id')->on('payment_provider_accounts')->cascadeOnDelete();
                $table->foreign('last_updated_by_user_id', 'mpop_last_user_fk')->references('id')->on('users')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('merchant_payment_onboarding_representatives')) {
            Schema::create('merchant_payment_onboarding_representatives', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('store_id');
                $table->unsignedBigInteger('payment_provider_account_id');
                $table->unsignedBigInteger('merchant_payment_onboarding_profile_id');
                $table->string('full_name')->nullable();
                $table->string('email')->nullable();
                $table->string('phone')->nullable();
                $table->string('role_title')->nullable();
                $table->date('date_of_birth')->nullable();
                $table->string('nationality', 8)->nullable();
                $table->string('id_document_type', 40)->nullable();
                $table->string('id_document_number')->nullable();
                $table->string('status', 40)->default('draft');
                $table->timestamps();

                $table->index('store_id', 'mpor_store_idx');
                $table->index('payment_provider_account_id', 'mpor_provider_idx');
                $table->foreign('store_id', 'mpor_store_fk')->references('id')->on('stores')->cascadeOnDelete();
                $table->foreign('payment_provider_account_id', 'mpor_provider_fk')->references('id')->on('payment_provider_accounts')->cascadeOnDelete();
                $table->foreign('merchant_payment_onboarding_profile_id', 'mpor_profile_fk')->references('id')->on('merchant_payment_onboarding_profiles')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('merchant_payment_onboarding_documents')) {
            Schema::create('merchant_payment_onboarding_documents', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('store_id');
                $table->unsignedBigInteger('payment_provider_account_id');
                $table->unsignedBigInteger('merchant_payment_onboarding_profile_id');
                $table->string('document_type', 60);
                $table->string('storage_disk', 40)->nullable();
                $table->string('storage_path')->nullable();
                $table->string('provider_file_id', 120)->nullable();
                $table->string('status', 40)->default('draft');
                $table->timestamp('uploaded_at')->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamp('verified_at')->nullable();
                $table->timestamp('rejected_at')->nullable();
                $table->text('rejection_reason')->nullable();
                $table->timestamps();

                $table->index('store_id', 'mpod_store_idx');
                $table->index('payment_provider_account_id', 'mpod_provider_idx');
                $table->foreign('store_id', 'mpod_store_fk')->references('id')->on('stores')->cascadeOnDelete();
                $table->foreign('payment_provider_account_id', 'mpod_provider_fk')->references('id')->on('payment_provider_accounts')->cascadeOnDelete();
                $table->foreign('merchant_payment_onboarding_profile_id', 'mpod_profile_fk')->references('id')->on('merchant_payment_onboarding_profiles')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('payment_provider_account_status_logs')) {
            Schema::create('payment_provider_account_status_logs', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('payment_provider_account_id');
                $table->string('from_onboarding_status', 40)->nullable();
                $table->string('to_onboarding_status', 40)->nullable();
                $table->string('from_provider_status', 40)->nullable();
                $table->string('to_provider_status', 40)->nullable();
                $table->string('from_verification_status', 40)->nullable();
                $table->string('to_verification_status', 40)->nullable();
                $table->boolean('from_payments_enabled')->nullable();
                $table->boolean('to_payments_enabled')->nullable();
                $table->string('source', 60);
                $table->string('actor_type', 120)->nullable();
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->text('reason')->nullable();
                $table->json('payload_json')->nullable();
                $table->timestamps();

                $table->index('payment_provider_account_id', 'ppasl_provider_idx');
                $table->index('source', 'ppasl_source_idx');
                $table->foreign('payment_provider_account_id', 'ppasl_provider_fk')->references('id')->on('payment_provider_accounts')->cascadeOnDelete();
            });
        }

        DB::table('payment_provider_accounts')
            ->orderBy('id')
            ->get()
            ->each(function (object $row): void {
                $metadata = json_decode($row->metadata_json ?? 'null', true) ?: [];
                $submittedAt = data_get($metadata, 'merchant_onboarding.submitted_at')
                    ?? data_get($metadata, 'last_onboarding_submission_at');
                $statusPayload = data_get($metadata, 'last_status_refresh_response')
                    ?? data_get($metadata, 'response');

                $mapped = match ($row->status) {
                    'active' => [
                        'onboarding_status' => 'completed',
                        'provider_status' => 'live',
                        'verification_status' => 'verified',
                        'payments_enabled' => true,
                        'payouts_enabled' => true,
                        'activated_at' => $row->updated_at,
                        'registered_at' => $row->updated_at,
                    ],
                    'pending_review' => [
                        'onboarding_status' => 'submitted',
                        'provider_status' => 'registered',
                        'verification_status' => 'pending_review',
                        'payments_enabled' => false,
                        'payouts_enabled' => false,
                        'registered_at' => $row->updated_at,
                    ],
                    'pending_verification' => [
                        'onboarding_status' => 'submitted',
                        'provider_status' => 'pending_verification',
                        'verification_status' => 'pending_review',
                        'payments_enabled' => false,
                        'payouts_enabled' => false,
                        'registered_at' => $row->updated_at,
                    ],
                    'needs_action' => [
                        'onboarding_status' => 'needs_action',
                        'provider_status' => 'awaiting_docs',
                        'verification_status' => 'needs_action',
                        'payments_enabled' => false,
                        'payouts_enabled' => false,
                        'registered_at' => $row->updated_at,
                        'needs_action_reason' => data_get($metadata, 'last_setup_error') ?: 'Additional payment onboarding details are required.',
                    ],
                    'rejected' => [
                        'onboarding_status' => 'needs_action',
                        'provider_status' => 'rejected',
                        'verification_status' => 'rejected',
                        'payments_enabled' => false,
                        'payouts_enabled' => false,
                        'registered_at' => $row->updated_at,
                        'disabled_at' => $row->updated_at,
                        'rejection_reason' => data_get($metadata, 'last_setup_error') ?: 'Payment onboarding was rejected.',
                    ],
                    'suspended' => [
                        'onboarding_status' => 'completed',
                        'provider_status' => 'suspended',
                        'verification_status' => 'verified',
                        'payments_enabled' => false,
                        'payouts_enabled' => false,
                        'registered_at' => $row->updated_at,
                        'disabled_at' => $row->updated_at,
                    ],
                    default => [
                        'onboarding_status' => $submittedAt === null ? 'not_started' : 'submitted',
                        'provider_status' => 'unknown',
                        'verification_status' => $submittedAt === null ? 'not_started' : 'awaiting_submission',
                        'payments_enabled' => false,
                        'payouts_enabled' => false,
                    ],
                };

                DB::table('payment_provider_accounts')
                    ->where('id', $row->id)
                    ->update([
                        'provider_account_type' => 'managed',
                        'onboarding_status' => $mapped['onboarding_status'],
                        'provider_status' => $mapped['provider_status'],
                        'verification_status' => $mapped['verification_status'],
                        'payments_enabled' => $mapped['payments_enabled'],
                        'payouts_enabled' => $mapped['payouts_enabled'],
                        'submitted_at' => $submittedAt ? Carbon::parse($submittedAt) : null,
                        'registered_at' => isset($mapped['registered_at']) ? Carbon::parse((string) $mapped['registered_at']) : null,
                        'activated_at' => isset($mapped['activated_at']) ? Carbon::parse((string) $mapped['activated_at']) : null,
                        'disabled_at' => isset($mapped['disabled_at']) ? Carbon::parse((string) $mapped['disabled_at']) : null,
                        'last_provider_sync_at' => $statusPayload !== null ? Carbon::parse((string) ($row->updated_at ?? now())) : null,
                        'needs_action_reason' => $mapped['needs_action_reason'] ?? null,
                        'rejection_reason' => $mapped['rejection_reason'] ?? null,
                        'missing_requirements_json' => null,
                        'provider_status_payload_json' => $statusPayload,
                    ]);

                DB::table('merchant_payment_onboarding_profiles')->updateOrInsert(
                    ['payment_provider_account_id' => $row->id],
                    [
                        'store_id' => $row->store_id,
                        'entity_type' => 'business',
                        'business_name' => data_get($metadata, 'submitted_business_name'),
                        'legal_business_name' => null,
                        'business_email' => data_get($metadata, 'submitted_email'),
                        'business_phone' => null,
                        'business_description' => null,
                        'industry_category' => null,
                        'country_of_incorporation' => null,
                        'registration_date' => null,
                        'registration_number' => null,
                        'tax_identification_number' => null,
                        'website_url' => null,
                        'address_line1' => null,
                        'address_line2' => null,
                        'city' => null,
                        'province' => null,
                        'postal_code' => null,
                        'country_code' => null,
                        'status' => $mapped['onboarding_status'],
                        'submitted_at' => $submittedAt ? Carbon::parse($submittedAt) : null,
                        'last_updated_by_user_id' => null,
                        'created_at' => $row->created_at,
                        'updated_at' => $row->updated_at,
                    ],
                );

                DB::table('payment_provider_account_status_logs')->updateOrInsert(
                    [
                        'payment_provider_account_id' => $row->id,
                        'source' => 'm6_6_backfill',
                    ],
                    [
                        'from_onboarding_status' => null,
                        'to_onboarding_status' => $mapped['onboarding_status'],
                        'from_provider_status' => null,
                        'to_provider_status' => $mapped['provider_status'],
                        'from_verification_status' => null,
                        'to_verification_status' => $mapped['verification_status'],
                        'from_payments_enabled' => null,
                        'to_payments_enabled' => $mapped['payments_enabled'],
                        'actor_type' => null,
                        'actor_id' => null,
                        'reason' => 'Backfilled structured managed sub-account lifecycle fields.',
                        'payload_json' => $statusPayload,
                        'created_at' => $row->updated_at,
                        'updated_at' => $row->updated_at,
                    ],
                );
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_provider_account_status_logs');
        Schema::dropIfExists('merchant_payment_onboarding_documents');
        Schema::dropIfExists('merchant_payment_onboarding_representatives');
        Schema::dropIfExists('merchant_payment_onboarding_profiles');

        $columns = collect([
            'provider_account_type',
            'onboarding_status',
            'provider_status',
            'verification_status',
            'payments_enabled',
            'payouts_enabled',
            'account_holder_id',
            'submitted_at',
            'registered_at',
            'activated_at',
            'disabled_at',
            'last_provider_sync_at',
            'needs_action_reason',
            'rejection_reason',
            'missing_requirements_json',
            'provider_status_payload_json',
        ])->filter(fn (string $column): bool => Schema::hasColumn('payment_provider_accounts', $column))
            ->values()
            ->all();

        if ($columns !== []) {
            Schema::table('payment_provider_accounts', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }
};
