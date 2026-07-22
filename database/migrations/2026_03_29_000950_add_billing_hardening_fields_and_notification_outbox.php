<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('store_subscriptions') && ! Schema::hasColumn('store_subscriptions', 'past_due_days')) {
            Schema::table('store_subscriptions', function (Blueprint $table): void {
                $table->unsignedInteger('past_due_days')->default(0)->after('past_due_since');
            });
        }

        if (! Schema::hasTable('notification_outbox')) {
            Schema::create('notification_outbox', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->string('event_key', 80);
                $table->string('channel', 20);
                $table->string('recipient', 190)->nullable();
                $table->string('target_type', 80)->nullable();
                $table->unsignedBigInteger('target_id')->nullable();
                $table->string('dedupe_key', 190)->unique();
                $table->json('payload_json')->nullable();
                $table->string('status', 20)->default('pending');
                $table->dateTime('queued_at')->nullable();
                $table->dateTime('sent_at')->nullable();
                $table->dateTime('failed_at')->nullable();
                $table->dateTime('cancelled_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamps();

                $table->index(['store_id', 'event_key', 'status']);
                $table->index(['target_type', 'target_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_outbox');

        if (Schema::hasTable('store_subscriptions') && Schema::hasColumn('store_subscriptions', 'past_due_days')) {
            Schema::table('store_subscriptions', function (Blueprint $table): void {
                $table->dropColumn('past_due_days');
            });
        }
    }
};
