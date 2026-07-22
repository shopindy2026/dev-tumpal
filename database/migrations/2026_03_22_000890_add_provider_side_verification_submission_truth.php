<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $providerColumns = [
            'provider_verification_method' => fn (Blueprint $table) => $table->string('provider_verification_method', 60)->nullable()->after('provider_account_type'),
            'requires_provider_handoff' => fn (Blueprint $table) => $table->boolean('requires_provider_handoff')->default(false)->after('provider_verification_method'),
            'handoff_url' => fn (Blueprint $table) => $table->string('handoff_url')->nullable()->after('requires_provider_handoff'),
            'provider_next_action' => fn (Blueprint $table) => $table->string('provider_next_action', 80)->nullable()->after('handoff_url'),
            'provider_next_action_payload_json' => fn (Blueprint $table) => $table->json('provider_next_action_payload_json')->nullable()->after('provider_status_payload_json'),
            'webhook_status' => fn (Blueprint $table) => $table->string('webhook_status', 40)->default('unknown')->after('provider_next_action'),
            'webhook_configured_at' => fn (Blueprint $table) => $table->timestamp('webhook_configured_at')->nullable()->after('webhook_status'),
            'last_webhook_received_at' => fn (Blueprint $table) => $table->timestamp('last_webhook_received_at')->nullable()->after('webhook_configured_at'),
        ];

        foreach ($providerColumns as $column => $definition) {
            if (Schema::hasColumn('payment_provider_accounts', $column)) {
                continue;
            }

            Schema::table('payment_provider_accounts', function (Blueprint $table) use ($definition): void {
                $definition($table);
            });
        }

        $documentColumns = [
            'provider_submission_status' => fn (Blueprint $table) => $table->string('provider_submission_status', 40)->nullable()->after('provider_file_id'),
            'provider_document_reference' => fn (Blueprint $table) => $table->string('provider_document_reference', 160)->nullable()->after('provider_submission_status'),
            'provider_rejection_reason' => fn (Blueprint $table) => $table->text('provider_rejection_reason')->nullable()->after('rejection_reason'),
            'provider_last_synced_at' => fn (Blueprint $table) => $table->timestamp('provider_last_synced_at')->nullable()->after('provider_rejection_reason'),
            'submitted_to_provider_at' => fn (Blueprint $table) => $table->timestamp('submitted_to_provider_at')->nullable()->after('provider_last_synced_at'),
            'accepted_by_provider_at' => fn (Blueprint $table) => $table->timestamp('accepted_by_provider_at')->nullable()->after('submitted_to_provider_at'),
            'rejected_by_provider_at' => fn (Blueprint $table) => $table->timestamp('rejected_by_provider_at')->nullable()->after('accepted_by_provider_at'),
            'provider_payload_json' => fn (Blueprint $table) => $table->json('provider_payload_json')->nullable()->after('rejected_by_provider_at'),
        ];

        foreach ($documentColumns as $column => $definition) {
            if (Schema::hasColumn('merchant_payment_onboarding_documents', $column)) {
                continue;
            }

            Schema::table('merchant_payment_onboarding_documents', function (Blueprint $table) use ($definition): void {
                $definition($table);
            });
        }

        if (! Schema::hasTable('payment_provider_account_requirements')) {
            Schema::create('payment_provider_account_requirements', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('store_id');
                $table->unsignedBigInteger('payment_provider_account_id');
                $table->unsignedBigInteger('merchant_payment_onboarding_document_id')->nullable();
                $table->string('scope', 40);
                $table->string('requirement_code', 120);
                $table->string('merchant_label', 160);
                $table->text('description')->nullable();
                $table->string('status', 40);
                $table->string('source', 20);
                $table->string('provider_reference', 160)->nullable();
                $table->json('provider_payload_json')->nullable();
                $table->timestamp('first_seen_at')->nullable();
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();

                $table->index(['store_id', 'payment_provider_account_id'], 'ppar_store_provider_idx');
                $table->unique(['payment_provider_account_id', 'source', 'requirement_code'], 'ppar_provider_source_code_unq');
                $table->foreign('store_id', 'ppar_store_fk')->references('id')->on('stores')->cascadeOnDelete();
                $table->foreign('payment_provider_account_id', 'ppar_provider_fk')->references('id')->on('payment_provider_accounts')->cascadeOnDelete();
                $table->foreign('merchant_payment_onboarding_document_id', 'ppar_doc_fk')->references('id')->on('merchant_payment_onboarding_documents')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_provider_account_requirements');

        foreach ([
            'provider_submission_status',
            'provider_document_reference',
            'provider_rejection_reason',
            'provider_last_synced_at',
            'submitted_to_provider_at',
            'accepted_by_provider_at',
            'rejected_by_provider_at',
            'provider_payload_json',
        ] as $column) {
            if (Schema::hasColumn('merchant_payment_onboarding_documents', $column)) {
                Schema::table('merchant_payment_onboarding_documents', function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }

        foreach ([
            'provider_verification_method',
            'requires_provider_handoff',
            'handoff_url',
            'provider_next_action',
            'provider_next_action_payload_json',
            'webhook_status',
            'webhook_configured_at',
            'last_webhook_received_at',
        ] as $column) {
            if (Schema::hasColumn('payment_provider_accounts', $column)) {
                Schema::table('payment_provider_accounts', function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
