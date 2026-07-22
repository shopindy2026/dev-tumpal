<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('store_risk_states')) {
            Schema::create('store_risk_states', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->unique()->constrained()->cascadeOnDelete();
                $table->unsignedInteger('score')->default(0);
                $table->string('risk_level', 16)->default('low');
                $table->string('operator_state', 24)->default('monitoring');
                $table->timestamp('last_flagged_at')->nullable();
                $table->timestamp('last_reviewed_at')->nullable();
                $table->foreignId('last_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['risk_level', 'operator_state']);
                $table->index(['operator_state', 'last_flagged_at']);
            });
        }

        if (! Schema::hasTable('store_risk_flags')) {
            Schema::create('store_risk_flags', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->string('category', 32);
                $table->string('signal_key', 120);
                $table->string('signal_label', 160);
                $table->unsignedInteger('points')->default(0);
                $table->string('status', 24)->default('active');
                $table->string('observed_value', 255)->nullable();
                $table->json('context_json')->nullable();
                $table->text('explanation')->nullable();
                $table->timestamp('first_detected_at')->nullable();
                $table->timestamp('last_detected_at')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamp('ignored_at')->nullable();
                $table->timestamps();

                $table->unique(['store_id', 'signal_key']);
                $table->index(['store_id', 'status']);
                $table->index(['category', 'status']);
                $table->index(['status', 'last_detected_at']);
            });
        }

        if (! Schema::hasTable('store_risk_notes')) {
            Schema::create('store_risk_notes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
                $table->text('body');
                $table->timestamps();

                $table->index(['store_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('store_risk_actions')) {
            Schema::create('store_risk_actions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('actor_id')->constrained('users')->cascadeOnDelete();
                $table->string('action', 64);
                $table->string('old_operator_state', 24)->nullable();
                $table->string('new_operator_state', 24)->nullable();
                $table->text('reason')->nullable();
                $table->json('context_json')->nullable();
                $table->timestamps();

                $table->index(['store_id', 'created_at']);
                $table->index(['action', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('store_risk_actions');
        Schema::dropIfExists('store_risk_notes');
        Schema::dropIfExists('store_risk_flags');
        Schema::dropIfExists('store_risk_states');
    }
};
