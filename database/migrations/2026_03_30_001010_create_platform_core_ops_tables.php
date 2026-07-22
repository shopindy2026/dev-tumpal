<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('store_support_notes')) {
            Schema::create('store_support_notes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('platform_admin_user_id')->constrained('users')->cascadeOnDelete();
                $table->text('body');
                $table->json('tags_json')->nullable();
                $table->timestamps();

                $table->index(['store_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('merchant_audit_logs')) {
            Schema::create('merchant_audit_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('action', 120);
                $table->string('entity_type', 120)->nullable();
                $table->string('entity_id', 120)->nullable();
                $table->string('route_name', 160)->nullable();
                $table->string('method', 12)->nullable();
                $table->json('details_json')->nullable();
                $table->timestamps();

                $table->index(['store_id', 'created_at']);
                $table->index(['action', 'created_at']);
            });
        }

        if (! Schema::hasTable('platform_audit_logs')) {
            Schema::create('platform_audit_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('action', 120);
                $table->string('entity_type', 120)->nullable();
                $table->string('entity_id', 120)->nullable();
                $table->string('route_name', 160)->nullable();
                $table->string('method', 12)->nullable();
                $table->json('details_json')->nullable();
                $table->timestamps();

                $table->index(['store_id', 'created_at']);
                $table->index(['action', 'created_at']);
            });
        }

        if (Schema::hasTable('store_support_notes')) {
            Schema::table('store_support_notes', function (Blueprint $table): void {
                if (! Schema::hasColumn('store_support_notes', 'platform_admin_user_id')) {
                    $table->foreignId('platform_admin_user_id')->nullable()->after('store_id')->constrained('users')->nullOnDelete();
                }

                if (! Schema::hasColumn('store_support_notes', 'body')) {
                    $table->text('body')->nullable()->after('platform_admin_user_id');
                }
            });

            if (Schema::hasColumn('store_support_notes', 'created_by_platform_admin_id') && Schema::hasColumn('store_support_notes', 'platform_admin_user_id')) {
                DB::table('store_support_notes')
                    ->whereNull('platform_admin_user_id')
                    ->update([
                        'platform_admin_user_id' => DB::raw('created_by_platform_admin_id'),
                    ]);
            }

            if (Schema::hasColumn('store_support_notes', 'note_body') && Schema::hasColumn('store_support_notes', 'body')) {
                DB::table('store_support_notes')
                    ->whereNull('body')
                    ->update([
                        'body' => DB::raw('note_body'),
                    ]);
            }
        }

        foreach (['merchant_audit_logs', 'platform_audit_logs'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                if (! Schema::hasColumn($tableName, 'details_json')) {
                    $table->json('details_json')->nullable()->after('method');
                }
            });

            if (Schema::hasColumn($tableName, 'metadata_json') && Schema::hasColumn($tableName, 'details_json')) {
                DB::table($tableName)
                    ->whereNull('details_json')
                    ->update([
                        'details_json' => DB::raw('metadata_json'),
                    ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_audit_logs');
        Schema::dropIfExists('merchant_audit_logs');
        Schema::dropIfExists('store_support_notes');
    }
};
