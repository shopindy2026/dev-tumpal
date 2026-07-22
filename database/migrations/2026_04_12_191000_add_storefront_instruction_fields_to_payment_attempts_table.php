<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->string('customer_instruction_mode', 40)->nullable()->after('xendit_capture_method');
            $table->json('customer_instruction_payload_json')->nullable()->after('customer_instruction_mode');
        });
    }

    public function down(): void
    {
        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->dropColumn([
                'customer_instruction_mode',
                'customer_instruction_payload_json',
            ]);
        });
    }
};
