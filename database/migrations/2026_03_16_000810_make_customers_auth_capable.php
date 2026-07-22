<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->timestamp('email_verified_at')->nullable()->after('email');
            $table->string('password')->nullable()->after('phone_normalized');
            $table->rememberToken();
            $table->string('phone_raw', 40)->nullable()->change();
            $table->string('phone_normalized', 40)->nullable()->change();
        });

        DB::table('customers')->update([
            'email' => DB::raw('LOWER(email)'),
        ]);

        $customers = DB::table('customers')
            ->select('id', 'user_id', 'email', 'name')
            ->orderBy('id')
            ->get();

        foreach ($customers as $customer) {
            $legacyUser = null;

            if ($customer->user_id !== null) {
                $legacyUser = DB::table('users')->where('id', $customer->user_id)->first();
            }

            if ($legacyUser === null && $customer->email !== null && trim((string) $customer->email) !== '') {
                $legacyUser = DB::table('users')
                    ->whereRaw('LOWER(email) = ?', [strtolower((string) $customer->email)])
                    ->first();
            }

            if ($legacyUser === null) {
                continue;
            }

            DB::table('customers')
                ->where('id', $customer->id)
                ->update([
                    'name' => $customer->name ?: $legacyUser->name,
                    'password' => $legacyUser->password,
                    'remember_token' => $legacyUser->remember_token,
                    'email_verified_at' => $legacyUser->email_verified_at,
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->string('phone_raw', 40)->nullable(false)->change();
            $table->string('phone_normalized', 40)->nullable(false)->change();
            $table->dropColumn([
                'email_verified_at',
                'password',
                'remember_token',
            ]);
        });
    }
};
