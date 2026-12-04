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
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('outlet_id', 8);
            $table->string('order_id', 8);
            $table->string('product_id');

            $table->foreign('tenant_id')->references('tenant_id')->on('tenants')->onDelete('cascade');
            $table->foreign('outlet_id')->references('outlet_id')->on('outlets')->onDelete('cascade');
            $table->foreign('order_id')->references('order_id')->on('orders')->onDelete('cascade');
            $table->foreign('product_id')->references('product_id')->on('products')->onDelete('cascade');

            $table->integer('quantity')->default(1)->comment('Jumlah item yang dipesan');
            $table->integer('unit_price')->default(0)->comment('Harga satuan saat transaksi');
            $table->integer('subtotal')->default(0)->comment('Hasil perkalian quantity * unit_price');
            $table->timestamps();

            $table->index(['tenant_id', 'outlet_id', 'order_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
