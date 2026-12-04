<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $tables = ['tenants', 'subscriptions', 'tenant_subscriptions'];

    private array $withProfessional = ['trial', 'starter', 'business', 'professional', 'enterprise'];

    private array $withoutProfessional = ['trial', 'starter', 'business', 'enterprise'];

    /**
     * Landing page menjual paket Professional, jadi enum database juga harus mendukungnya.
     */
    public function up(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $column) {
                $column->enum('service_type', $this->withProfessional)->default('trial')->change();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            // Hindari enum out-of-range saat kembali ke daftar lama.
            DB::table($table)->where('service_type', 'professional')->update(['service_type' => 'business']);

            Schema::table($table, function (Blueprint $column) {
                $column->enum('service_type', $this->withoutProfessional)->default('trial')->change();
            });
        }
    }
};
