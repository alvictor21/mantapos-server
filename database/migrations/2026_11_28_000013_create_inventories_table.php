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
        Schema::create('inventories', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('outlet_id', 8);
            $table->foreign('tenant_id')->references('tenant_id')->on('tenants')->onDelete('cascade');
            $table->foreign('outlet_id')->references('outlet_id')->on('outlets')->onDelete('cascade');
            $table->string('goods')->comment('Nama bahan mentah / baku');
            $table->integer('stock')->default(0);
            $table->enum('units', ['kg', 'pcs', 'gr', 'lt'])->default('pcs');
            $table->enum('goods_status', ['available', 'running low', 'empty'])->default('available');
            $table->timestamps();

            $table->index(['tenant_id', 'outlet_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventories');
    }
};
