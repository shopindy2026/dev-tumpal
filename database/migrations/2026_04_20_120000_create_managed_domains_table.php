<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('managed_domains', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->string('domain_name')->unique();
            $table->string('registrar_provider', 50);
            $table->string('registrar_domain_id')->nullable()->index();
            $table->string('lifecycle_status', 50);
            $table->boolean('is_storefront_ready')->default(false);
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('registration_expires_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();

            $table->unique(['id', 'store_id'], 'managed_domains_id_store_unique');
            $table->index(['store_id', 'lifecycle_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('managed_domains');
    }
};
