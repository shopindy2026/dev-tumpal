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
        if (Schema::hasTable('store_notification_settings')) {
            Schema::table('store_notification_settings', function (Blueprint $table): void {
                if (! Schema::hasColumn('store_notification_settings', 'sender_display_name')) {
                    $table->string('sender_display_name', 120)->nullable()->after('default_language');
                }

                if (! Schema::hasColumn('store_notification_settings', 'reply_to_email')) {
                    $table->string('reply_to_email')->nullable()->after('sender_display_name');
                }
            });
        }

        if (Schema::hasTable('notification_outbox')) {
            Schema::table('notification_outbox', function (Blueprint $table): void {
                if (! Schema::hasColumn('notification_outbox', 'sender_scope')) {
                    $table->string('sender_scope', 40)->nullable()->after('provider_message_id');
                }

                if (! Schema::hasColumn('notification_outbox', 'sender_name')) {
                    $table->string('sender_name')->nullable()->after('sender_scope');
                }

                if (! Schema::hasColumn('notification_outbox', 'sender_email')) {
                    $table->string('sender_email')->nullable()->after('sender_name');
                }

                if (! Schema::hasColumn('notification_outbox', 'reply_to_email')) {
                    $table->string('reply_to_email')->nullable()->after('sender_email');
                }

                if (! Schema::hasColumn('notification_outbox', 'provider')) {
                    $table->string('provider', 40)->nullable()->after('reply_to_email');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('notification_outbox')) {
            Schema::table('notification_outbox', function (Blueprint $table): void {
                foreach (['sender_scope', 'sender_name', 'sender_email', 'reply_to_email', 'provider'] as $column) {
                    if (Schema::hasColumn('notification_outbox', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('store_notification_settings')) {
            Schema::table('store_notification_settings', function (Blueprint $table): void {
                foreach (['sender_display_name', 'reply_to_email'] as $column) {
                    if (Schema::hasColumn('store_notification_settings', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
