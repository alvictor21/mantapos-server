<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Login supervisor menggunakan email, sehingga username tidak lagi diperlukan.
     */
    public function up(): void
    {
        if (Schema::hasColumn('supervisor_users', 'spv_username')) {
            Schema::table('supervisor_users', function (Blueprint $table) {
                $table->string('spv_username')->nullable()->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('supervisor_users', 'spv_username')) {
            // Isi nilai kosong terlebih dahulu agar constraint NOT NULL bisa dipulihkan.
            DB::table('supervisor_users')
                ->whereNull('spv_username')
                ->update(['spv_username' => DB::raw('spv_email')]);

            Schema::table('supervisor_users', function (Blueprint $table) {
                $table->string('spv_username')->nullable(false)->change();
            });
        }
    }
};
