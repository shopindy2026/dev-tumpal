<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('subscription_plans')) {
            Schema::create('subscription_plans', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 60)->unique();
                $table->string('name', 120);
                $table->string('billing_interval', 20)->default('monthly');
                $table->string('currency', 3)->default('IDR');
                $table->unsignedSmallInteger('trial_days')->default(7);
                $table->unsignedSmallInteger('intro_duration_months')->default(3);
                $table->unsignedInteger('intro_monthly_amount')->default(10000);
                $table->unsignedInteger('standard_monthly_amount')->default(99000);
                $table->unsignedSmallInteger('prepay_3_discount_bps')->default(0);
                $table->unsignedSmallInteger('prepay_6_discount_bps')->default(500);
                $table->unsignedSmallInteger('prepay_12_discount_bps')->default(1000);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('store_subscriptions')) {
            Schema::create('store_subscriptions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('subscription_plan_id')->constrained('subscription_plans')->restrictOnDelete();
                $table->string('status', 30)->default('active');
                $table->string('current_phase', 20)->default('trial');
                $table->dateTime('started_at');
                $table->dateTime('trial_ends_at');
                $table->dateTime('intro_ends_at')->nullable();
                $table->dateTime('current_period_starts_at')->nullable();
                $table->dateTime('current_period_ends_at')->nullable();
                $table->dateTime('prepaid_through_period_end')->nullable();
                $table->dateTime('next_invoice_at')->nullable();
                $table->dateTime('past_due_since')->nullable();
                $table->dateTime('grace_ends_at')->nullable();
                $table->dateTime('blocked_at')->nullable();
                $table->dateTime('last_evaluated_at')->nullable();
                $table->timestamps();

                $table->unique('store_id');
                $table->index(['status', 'current_phase']);
            });
        }

        if (! Schema::hasTable('subscription_invoices')) {
            Schema::create('subscription_invoices', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('store_subscription_id')->constrained('store_subscriptions')->cascadeOnDelete();
                $table->string('invoice_number', 40);
                $table->string('invoice_kind', 20)->default('recurring');
                $table->string('phase_snapshot', 20);
                $table->json('price_snapshot_json')->nullable();
                $table->dateTime('billing_period_starts_at')->nullable();
                $table->dateTime('billing_period_ends_at')->nullable();
                $table->unsignedInteger('subtotal_amount');
                $table->unsignedInteger('discount_amount')->default(0);
                $table->unsignedInteger('total_amount');
                $table->string('currency', 3)->default('IDR');
                $table->string('status', 20)->default('unpaid');
                $table->text('payment_link_url')->nullable();
                $table->string('payment_link_reference', 120)->nullable();
                $table->string('payment_provider', 30)->nullable();
                $table->json('provider_payload_json')->nullable();
                $table->dateTime('issued_at');
                $table->dateTime('due_at');
                $table->dateTime('paid_at')->nullable();
                $table->dateTime('expired_at')->nullable();
                $table->dateTime('voided_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['store_subscription_id', 'status']);
                $table->unique('invoice_number', 'sub_inv_number_unique');
                $table->index(['invoice_kind', 'billing_period_starts_at'], 'sub_inv_kind_period_idx');
                $table->index('payment_link_reference', 'sub_inv_link_ref_idx');
            });
        }

        if (! Schema::hasTable('subscription_prepay_orders')) {
            Schema::create('subscription_prepay_orders', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('store_subscription_id')->constrained('store_subscriptions')->cascadeOnDelete();
                $table->foreignId('subscription_invoice_id')->nullable()->constrained('subscription_invoices')->nullOnDelete();
                $table->unsignedSmallInteger('months_purchased');
                $table->unsignedInteger('gross_amount');
                $table->unsignedSmallInteger('discount_bps')->default(0);
                $table->unsignedInteger('discount_amount')->default(0);
                $table->unsignedInteger('net_amount');
                $table->dateTime('starts_from_period');
                $table->dateTime('covers_until_period');
                $table->string('status', 20)->default('pending');
                $table->dateTime('paid_at')->nullable();
                $table->timestamps();

                $table->index(['store_subscription_id', 'status']);
            });
        }

        if (! Schema::hasTable('billing_overrides')) {
            Schema::create('billing_overrides', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->string('type', 40)->default('checkout_enable');
                $table->text('reason');
                $table->dateTime('starts_at');
                $table->dateTime('ends_at');
                $table->foreignId('created_by_platform_admin_id')->nullable()->constrained('users')->nullOnDelete();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['store_id', 'type', 'is_active']);
            });
        }

        $this->ensureIndex('subscription_invoices', 'sub_inv_number_unique', 'ALTER TABLE `subscription_invoices` ADD UNIQUE KEY `sub_inv_number_unique` (`invoice_number`)');
        $this->ensureIndex('subscription_invoices', 'sub_inv_kind_period_idx', 'ALTER TABLE `subscription_invoices` ADD INDEX `sub_inv_kind_period_idx` (`invoice_kind`, `billing_period_starts_at`)');
        $this->ensureIndex('subscription_invoices', 'sub_inv_link_ref_idx', 'ALTER TABLE `subscription_invoices` ADD INDEX `sub_inv_link_ref_idx` (`payment_link_reference`)');
        $this->ensureIndex('subscription_prepay_orders', 'subscription_prepay_orders_store_subscription_id_status_index', 'ALTER TABLE `subscription_prepay_orders` ADD INDEX `subscription_prepay_orders_store_subscription_id_status_index` (`store_subscription_id`, `status`)');
        $this->ensureIndex('billing_overrides', 'billing_overrides_store_id_type_is_active_index', 'ALTER TABLE `billing_overrides` ADD INDEX `billing_overrides_store_id_type_is_active_index` (`store_id`, `type`, `is_active`)');
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_overrides');
        Schema::dropIfExists('subscription_prepay_orders');
        Schema::dropIfExists('subscription_invoices');
        Schema::dropIfExists('store_subscriptions');
        Schema::dropIfExists('subscription_plans');
    }

    private function ensureIndex(string $table, string $indexName, string $statement): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        if (! Schema::hasTable($table) || $this->indexExists($table, $indexName)) {
            return;
        }

        DB::statement($statement);
    }

    private function indexExists(string $table, string $indexName): bool
    {
        if (DB::getDriverName() === 'sqlite') {
            return false;
        }

        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('index_name', $indexName)
            ->exists();
    }
};
