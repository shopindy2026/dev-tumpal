<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40);
            $table->enum('type', ['percent', 'fixed']);
            $table->unsignedInteger('value');
            $table->enum('applies_to', ['items_subtotal'])->default('items_subtotal');
            $table->unsignedBigInteger('minimum_subtotal')->nullable();
            $table->unsignedInteger('usage_limit_total')->nullable();
            $table->enum('status', ['draft', 'active', 'inactive'])->default('draft');
            $table->text('notes')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();

            $table->unique(['store_id', 'code'], 'disc_store_code_uq');
            $table->index(['store_id', 'status'], 'disc_store_status_idx');
        });

        Schema::create('discount_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('discount_id')->constrained('discounts')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('code_snapshot', 40);
            $table->enum('discount_type_snapshot', ['percent', 'fixed']);
            $table->unsignedInteger('discount_value_snapshot');
            $table->unsignedBigInteger('discount_amount_snapshot');
            $table->timestamp('redeemed_at');
            $table->timestamps();

            $table->unique('order_id', 'disc_redemptions_order_uq');
            $table->index(['discount_id', 'redeemed_at'], 'disc_redemptions_disc_idx');
            $table->index(['store_id', 'redeemed_at'], 'disc_redemptions_store_idx');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->string('discount_code_snapshot', 40)->nullable()->after('items_subtotal_amount');
            $table->enum('discount_type_snapshot', ['percent', 'fixed'])->nullable()->after('discount_code_snapshot');
            $table->unsignedInteger('discount_value_snapshot')->nullable()->after('discount_type_snapshot');
            $table->unsignedBigInteger('items_subtotal_after_discount_amount')->default(0)->after('discount_amount');
        });

        DB::table('orders')->update([
            'items_subtotal_after_discount_amount' => DB::raw('CASE WHEN items_subtotal_amount - discount_amount < 0 THEN 0 ELSE items_subtotal_amount - discount_amount END'),
        ]);
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn([
                'discount_code_snapshot',
                'discount_type_snapshot',
                'discount_value_snapshot',
                'items_subtotal_after_discount_amount',
            ]);
        });

        Schema::dropIfExists('discount_redemptions');
        Schema::dropIfExists('discounts');
    }
};
