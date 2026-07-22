<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchant_payment_onboarding_profiles', function (Blueprint $table): void {
            $table->text('ktp_number')->nullable()->change();
        });

        Schema::table('merchant_payment_onboarding_representatives', function (Blueprint $table): void {
            $table->text('id_document_number')->nullable()->change();
        });

        Schema::table('merchant_payment_onboarding_documents', function (Blueprint $table): void {
            $table->text('storage_path')->nullable()->change();
        });

        $this->encryptColumn('merchant_payment_onboarding_profiles', 'ktp_number');
        $this->encryptColumn('merchant_payment_onboarding_representatives', 'id_document_number');
        $this->encryptColumn('merchant_payment_onboarding_documents', 'storage_path');
    }

    public function down(): void
    {
        $this->decryptColumn('merchant_payment_onboarding_profiles', 'ktp_number');
        $this->decryptColumn('merchant_payment_onboarding_representatives', 'id_document_number');
        $this->decryptColumn('merchant_payment_onboarding_documents', 'storage_path');

        Schema::table('merchant_payment_onboarding_profiles', function (Blueprint $table): void {
            $table->string('ktp_number', 80)->nullable()->change();
        });

        Schema::table('merchant_payment_onboarding_representatives', function (Blueprint $table): void {
            $table->string('id_document_number')->nullable()->change();
        });

        Schema::table('merchant_payment_onboarding_documents', function (Blueprint $table): void {
            $table->string('storage_path')->nullable()->change();
        });
    }

    private function encryptColumn(string $table, string $column): void
    {
        DB::table($table)
            ->whereNotNull($column)
            ->orderBy('id')
            ->chunkById(100, function ($rows) use ($table, $column): void {
                foreach ($rows as $row) {
                    $value = (string) $row->{$column};

                    if ($value === '' || $this->isEncryptedString($value)) {
                        continue;
                    }

                    DB::table($table)
                        ->where('id', $row->id)
                        ->update([$column => Crypt::encryptString($value)]);
                }
            });
    }

    private function decryptColumn(string $table, string $column): void
    {
        DB::table($table)
            ->whereNotNull($column)
            ->orderBy('id')
            ->chunkById(100, function ($rows) use ($table, $column): void {
                foreach ($rows as $row) {
                    $value = (string) $row->{$column};

                    if ($value === '') {
                        continue;
                    }

                    try {
                        $decrypted = Crypt::decryptString($value);
                    } catch (DecryptException) {
                        continue;
                    }

                    DB::table($table)
                        ->where('id', $row->id)
                        ->update([$column => $decrypted]);
                }
            });
    }

    private function isEncryptedString(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
};
