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
        Schema::table('store_themes', function (Blueprint $table): void {
            $table->timestamp('selected_at')->nullable()->after('global_settings_json');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('store_themes', function (Blueprint $table): void {
            $table->dropColumn('selected_at');
        });
    }
};
