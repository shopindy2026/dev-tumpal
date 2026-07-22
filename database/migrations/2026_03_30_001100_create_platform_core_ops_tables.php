<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('store_support_notes')) {
            Schema::create('store_support_notes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('platform_admin_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('body')->nullable();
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
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_audit_logs');
        Schema::dropIfExists('merchant_audit_logs');
        Schema::dropIfExists('store_support_notes');
    }
};
