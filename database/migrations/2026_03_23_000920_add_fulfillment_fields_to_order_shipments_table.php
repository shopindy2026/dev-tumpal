<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('order_shipments')) {
            return;
        }

        if (! Schema::hasColumn('order_shipments', 'packed_at')) {
            Schema::table('order_shipments', function (Blueprint $table): void {
                $table->dateTime('packed_at')->nullable()->after('tracking_number');
            });
        }

        if (! Schema::hasColumn('order_shipments', 'tracking_url')) {
            Schema::table('order_shipments', function (Blueprint $table): void {
                $table->string('tracking_url', 255)->nullable()->after('shipped_at');
            });
        }

        if (! Schema::hasColumn('order_shipments', 'notes')) {
            Schema::table('order_shipments', function (Blueprint $table): void {
                $table->text('notes')->nullable()->after('tracking_url');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('order_shipments')) {
            return;
        }

        $columns = array_values(array_filter([
            Schema::hasColumn('order_shipments', 'packed_at') ? 'packed_at' : null,
            Schema::hasColumn('order_shipments', 'tracking_url') ? 'tracking_url' : null,
            Schema::hasColumn('order_shipments', 'notes') ? 'notes' : null,
        ]));

        if ($columns === []) {
            return;
        }

        Schema::table('order_shipments', function (Blueprint $table) use ($columns): void {
            $table->dropColumn($columns);
        });
    }
};
