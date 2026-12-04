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
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->unique()->comment('1 Tenant memiliki 1 konfigurasi profil brand');
            $table->foreign('tenant_id')->references('tenant_id')->on('tenants')->onDelete('cascade');
            $table->string('business_name');
            $table->string('business_email');
            $table->string('business_phone', 20)->nullable()->comment('Menggunakan string/varchar agar angka 0 di depan tidak hilang');
            $table->string('business_category')->default('Food & Beverage');
            $table->decimal('tarif_ppn', 5, 2)->default(12.00)->comment('Persentase PPN default 12%');
            $table->text('header_struk')->nullable();
            $table->text('footer_struk')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('brands');
    }
};
