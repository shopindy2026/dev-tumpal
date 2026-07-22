<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_domains', function (Blueprint $table): void {
            $table->foreignId('managed_domain_id')->nullable();

            $table->index(['managed_domain_id', 'store_id'], 'store_domains_managed_domain_store_idx');
            $table->foreign(['managed_domain_id', 'store_id'], 'store_domains_managed_domain_store_fk')
                ->references(['id', 'store_id'])
                ->on('managed_domains')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('store_domains', function (Blueprint $table): void {
            $table->dropForeign('store_domains_managed_domain_store_fk');
            $table->dropIndex('store_domains_managed_domain_store_idx');
            $table->dropColumn('managed_domain_id');
        });
    }
};
