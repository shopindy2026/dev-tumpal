<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! $this->canIndexNotificationOutbox()) {
            return;
        }

        Schema::table('notification_outbox', function (Blueprint $table): void {
            $table->index(
                ['provider', 'provider_message_id', 'channel'],
                'notification_outbox_provider_message_channel_index',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('notification_outbox') || ! Schema::hasIndex('notification_outbox', 'notification_outbox_provider_message_channel_index')) {
            return;
        }

        Schema::table('notification_outbox', function (Blueprint $table): void {
            $table->dropIndex('notification_outbox_provider_message_channel_index');
        });
    }

    private function canIndexNotificationOutbox(): bool
    {
        return Schema::hasTable('notification_outbox')
            && Schema::hasColumn('notification_outbox', 'provider')
            && Schema::hasColumn('notification_outbox', 'provider_message_id')
            && Schema::hasColumn('notification_outbox', 'channel')
            && ! Schema::hasIndex('notification_outbox', 'notification_outbox_provider_message_channel_index');
    }
};
