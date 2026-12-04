<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
   public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('outlet_id', 8);
            $table->foreign('tenant_id')->references('tenant_id')->on('tenants')->onDelete('cascade');
            $table->foreign('outlet_id')->references('outlet_id')->on('outlets')->onDelete('cascade');
            $table->string('product_name');
            $table->string('product_id')->unique()->comment('Kode unik produk (misal: PRD-001)');
            $table->enum('category', ['food', 'beverages', 'snack', 'other'])->default('other');
            $table->integer('stock')->default(0);
            $table->integer('cogs')->default(0)->comment('Harga Pokok Penjualan / Modal');
            $table->integer('price')->default(0)->comment('Harga jual menu/produk');
            $table->enum('status', ['available', 'running low', 'sold out'])->default('available');
            $table->string('gambar_produk')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'outlet_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
