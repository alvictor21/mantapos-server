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
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('outlet_id', 8);
            $table->foreign('tenant_id')->references('tenant_id')->on('tenants')->onDelete('cascade');
            $table->foreign('outlet_id')->references('outlet_id')->on('outlets')->onDelete('cascade');
            $table->string('customer_id')->unique()->comment('Kode unik pelanggan');
            $table->string('customer_name');
            $table->string('customer_phone', 20)->nullable();
            $table->integer('visits')->default(1);
            $table->enum('member_status', ['bronze', 'silver', 'gold', 'diamond'])->default('bronze');
            $table->timestamps();

            $table->index(['tenant_id', 'outlet_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
