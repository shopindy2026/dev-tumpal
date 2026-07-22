<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('store_notification_settings')) {
            Schema::create('store_notification_settings', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->unique()->constrained()->cascadeOnDelete();
                $table->boolean('customer_whatsapp_enabled')->default(true);
                $table->boolean('customer_email_enabled')->default(true);
                $table->boolean('merchant_whatsapp_enabled')->default(true);
                $table->boolean('merchant_email_enabled')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('notification_templates')) {
            Schema::create('notification_templates', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->nullable()->constrained()->cascadeOnDelete();
                $table->string('scope', 30);
                $table->string('template_key', 190)->unique();
                $table->string('event_key', 80);
                $table->string('audience', 20);
                $table->string('channel', 20);
                $table->string('language', 5);
                $table->string('subject')->nullable();
                $table->longText('body')->nullable();
                $table->boolean('is_active')->nullable();
                $table->string('draft_subject')->nullable();
                $table->longText('draft_body')->nullable();
                $table->boolean('draft_is_active')->nullable();
                $table->dateTime('published_at')->nullable();
                $table->dateTime('draft_saved_at')->nullable();
                $table->timestamps();

                $table->index(['scope', 'event_key', 'channel', 'language'], 'notif_templates_scope_event_channel_lang_idx');
                $table->index(['store_id', 'event_key', 'channel', 'language'], 'notif_templates_store_event_channel_lang_idx');
            });
        }

        if (Schema::hasTable('notification_outbox')) {
            Schema::table('notification_outbox', function (Blueprint $table): void {
                if (! Schema::hasColumn('notification_outbox', 'audience')) {
                    $table->string('audience', 20)->nullable()->after('event_key');
                }

                if (! Schema::hasColumn('notification_outbox', 'language')) {
                    $table->string('language', 5)->nullable()->after('channel');
                }

                if (! Schema::hasColumn('notification_outbox', 'subject')) {
                    $table->string('subject')->nullable()->after('recipient');
                }

                if (! Schema::hasColumn('notification_outbox', 'body')) {
                    $table->longText('body')->nullable()->after('subject');
                }

                if (! Schema::hasColumn('notification_outbox', 'provider_message_id')) {
                    $table->string('provider_message_id', 190)->nullable()->after('body');
                }

                if (! Schema::hasColumn('notification_outbox', 'processing_started_at')) {
                    $table->dateTime('processing_started_at')->nullable()->after('queued_at');
                }

                if (! Schema::hasColumn('notification_outbox', 'attempt_count')) {
                    $table->unsignedInteger('attempt_count')->default(0)->after('processing_started_at');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('notification_outbox')) {
            Schema::table('notification_outbox', function (Blueprint $table): void {
                foreach (['audience', 'language', 'subject', 'body', 'provider_message_id', 'processing_started_at', 'attempt_count'] as $column) {
                    if (Schema::hasColumn('notification_outbox', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        Schema::dropIfExists('notification_templates');
        Schema::dropIfExists('store_notification_settings');
    }
};
