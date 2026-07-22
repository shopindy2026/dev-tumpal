<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('system_settings')) {
            Schema::create('system_settings', function (Blueprint $table): void {
                $table->id();
                $table->string('key', 190)->unique();
                $table->text('value')->nullable();
                $table->string('value_type', 20);
                $table->string('group', 50);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index('group');
                $table->index('updated_by');
            });
        }

        if (Schema::hasTable('store_notification_settings') && ! Schema::hasColumn('store_notification_settings', 'default_language')) {
            Schema::table('store_notification_settings', function (Blueprint $table): void {
                $table->string('default_language', 5)->default('id')->after('merchant_email_enabled');
            });
        }

        DB::table('system_settings')->insertOrIgnore([
            $this->row('billing.trial_days', 7, 'integer', 'billing'),
            $this->row('billing.intro_price_amount', 10000, 'integer', 'billing'),
            $this->row('billing.intro_duration_months', 3, 'integer', 'billing'),
            $this->row('billing.standard_monthly_price_amount', 99000, 'integer', 'billing'),
            $this->row('billing.prepay_3m_enabled', true, 'boolean', 'billing'),
            $this->row('billing.prepay_6m_enabled', true, 'boolean', 'billing'),
            $this->row('billing.prepay_6m_discount_percent', 5, 'integer', 'billing'),
            $this->row('billing.prepay_12m_enabled', true, 'boolean', 'billing'),
            $this->row('billing.prepay_12m_discount_percent', 10, 'integer', 'billing'),
            $this->row('billing.grace_period_days', 7, 'integer', 'billing'),
            $this->row('billing.reminder_schedule', [
                'invoice_created_enabled' => true,
                'due_date_enabled' => true,
                'overdue_enabled' => true,
                'final_enabled' => true,
            ], 'json', 'billing'),
            $this->row('platform_limits.max_custom_domains_per_store', 3, 'integer', 'platform_limits'),
            $this->row('notifications.default_customer_email_enabled', true, 'boolean', 'notifications'),
            $this->row('notifications.default_customer_whatsapp_enabled', true, 'boolean', 'notifications'),
            $this->row('notifications.default_merchant_email_enabled', true, 'boolean', 'notifications'),
            $this->row('notifications.default_merchant_whatsapp_enabled', true, 'boolean', 'notifications'),
            $this->row('notifications.default_language', 'id', 'enum', 'notifications'),
            $this->row('notifications.auto_apply_to_new_stores', true, 'boolean', 'notifications'),
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('store_notification_settings') && Schema::hasColumn('store_notification_settings', 'default_language')) {
            Schema::table('store_notification_settings', function (Blueprint $table): void {
                $table->dropColumn('default_language');
            });
        }

        Schema::dropIfExists('system_settings');
    }

    /**
     * @param  scalar|array<string, bool>  $value
     * @return array<string, mixed>
     */
    private function row(string $key, mixed $value, string $valueType, string $group): array
    {
        $timestamp = now();

        return [
            'key' => $key,
            'value' => is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR) : (string) $value,
            'value_type' => $valueType,
            'group' => $group,
            'updated_by' => null,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ];
    }
};
