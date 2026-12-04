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
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->unique()->comment('Pengenal unik tenant untuk isolasi multi-tenant');
            $table->string('business_name');
            $table->string('spv_email');
            $table->enum('service_type', ['trial', 'starter', 'business', 'enterprise'])->default('trial');
            $table->enum('status', ['active', 'suspended', 'expired'])->default('active');
            $table->timestamps();

            $table->index('tenant_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
