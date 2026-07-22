<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('xendit_split_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('provider_name', 40);
            $table->string('environment_key', 40);
            $table->string('method_code', 80);
            $table->decimal('commission_percent', 5, 2)->unsigned();
            $table->char('currency', 3)->default('IDR');
            $table->string('destination_mode', 40);
            $table->string('provider_split_rule_id', 120)->nullable();
            $table->string('sync_status', 40);
            $table->dateTime('last_synced_at')->nullable();
            $table->text('last_error_message')->nullable();
            $table->timestamps();

            $table->unique([
                'provider_name',
                'environment_key',
                'method_code',
                'commission_percent',
                'currency',
                'destination_mode',
            ], 'xendit_split_rules_registry_unique');
        });

        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->decimal('commission_percent', 5, 2)->unsigned()->nullable();
            $table->string('xendit_split_rule_registry_key', 191)->nullable();
        });

        Schema::table('transactions', function (Blueprint $table): void {
            $table->decimal('commission_percent', 5, 2)->unsigned()->nullable();
            $table->string('provider_split_rule_id', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropColumn([
                'commission_percent',
                'provider_split_rule_id',
            ]);
        });

        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->dropColumn([
                'commission_percent',
                'xendit_split_rule_registry_key',
            ]);
        });

        Schema::dropIfExists('xendit_split_rules');
    }
};
