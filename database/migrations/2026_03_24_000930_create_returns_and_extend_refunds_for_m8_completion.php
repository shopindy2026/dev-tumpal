<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('returns')) {
            Schema::create('returns', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('order_id')->constrained()->cascadeOnDelete();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('return_number', 40)->unique();
                $table->string('status', 40);
                $table->string('reason', 120)->nullable();
                $table->text('notes')->nullable();
                $table->dateTime('requested_at')->nullable();
                $table->dateTime('processed_at')->nullable();
                $table->dateTime('closed_at')->nullable();
                $table->timestamps();

                $table->index(['store_id', 'status']);
                $table->index(['order_id', 'status']);
            });
        }

        if (! Schema::hasTable('return_items')) {
            Schema::create('return_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('return_id')->constrained('returns')->cascadeOnDelete();
                $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('quantity');
                $table->string('reason', 120)->nullable();
                $table->text('notes')->nullable();
                $table->boolean('restock_to_sellable')->default(false);
                $table->dateTime('processed_at')->nullable();
                $table->timestamps();

                $table->index(['return_id', 'order_item_id']);
            });
        }

        if (Schema::hasTable('refunds') && ! Schema::hasColumn('refunds', 'return_id')) {
            Schema::table('refunds', function (Blueprint $table): void {
                $table->foreignId('return_id')->nullable()->after('payment_attempt_id')->constrained('returns')->nullOnDelete();
            });
        }

        if (Schema::hasTable('refunds') && ! Schema::hasColumn('refunds', 'refund_mode')) {
            Schema::table('refunds', function (Blueprint $table): void {
                $table->string('refund_mode', 20)->default('automatic')->after('provider_refund_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('refunds') && Schema::hasColumn('refunds', 'return_id')) {
            Schema::table('refunds', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('return_id');
            });
        }

        if (Schema::hasTable('refunds') && Schema::hasColumn('refunds', 'refund_mode')) {
            Schema::table('refunds', function (Blueprint $table): void {
                $table->dropColumn('refund_mode');
            });
        }

        Schema::dropIfExists('return_items');
        Schema::dropIfExists('returns');
    }
};
