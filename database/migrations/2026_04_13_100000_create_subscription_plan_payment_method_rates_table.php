<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('subscription_plan_payment_method_rates')) {
            Schema::create('subscription_plan_payment_method_rates', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('subscription_plan_id');
                $table->string('method_code', 80);
                $table->decimal('commission_percent', 5, 2)->unsigned();
                $table->timestamps();

                $table->foreign('subscription_plan_id', 'spm_rates_plan_fk')
                    ->references('id')
                    ->on('subscription_plans')
                    ->cascadeOnDelete();

                $table->unique([
                    'subscription_plan_id',
                    'method_code',
                ], 'subscription_plan_payment_method_rates_unique');
            });

            return;
        }

        $this->ensureUniqueIndex();
        $this->ensureForeignKey();
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_plan_payment_method_rates');
    }

    private function ensureUniqueIndex(): void
    {
        if ($this->constraintExists('subscription_plan_payment_method_rates_unique')) {
            return;
        }

        Schema::table('subscription_plan_payment_method_rates', function (Blueprint $table): void {
            $table->unique([
                'subscription_plan_id',
                'method_code',
            ], 'subscription_plan_payment_method_rates_unique');
        });
    }

    private function ensureForeignKey(): void
    {
        if ($this->constraintExists('spm_rates_plan_fk')) {
            return;
        }

        Schema::table('subscription_plan_payment_method_rates', function (Blueprint $table): void {
            $table->foreign('subscription_plan_id', 'spm_rates_plan_fk')
                ->references('id')
                ->on('subscription_plans')
                ->cascadeOnDelete();
        });
    }

    private function constraintExists(string $constraintName): bool
    {
        if (! $this->supportsConstraintIntrospection()) {
            return false;
        }

        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'subscription_plan_payment_method_rates')
            ->where('CONSTRAINT_NAME', $constraintName)
            ->exists();
    }

    private function supportsConstraintIntrospection(): bool
    {
        return DB::getDriverName() === 'mysql';
    }
};
