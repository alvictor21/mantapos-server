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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('outlet_id', 8);
            $table->foreign('tenant_id')->references('tenant_id')->on('tenants')->onDelete('cascade');
            $table->foreign('outlet_id')->references('outlet_id')->on('outlets')->onDelete('cascade');
            $table->string('order_id', 8)->unique()->comment('Nomor unik struk / invoice transaksi');
            $table->dateTime('order_time');
            $table->string('customer_id')->nullable();
            $table->foreign('customer_id')->references('customer_id')->on('customers')->nullOnDelete();
            $table->bigInteger('total_amount')->default(0)->comment('Total akumulasi pembayaran struk dari OrderItems');
            $table->enum('payment_method', ['transfer', 'qris', 'cash'])->default('cash');
            $table->enum('status', ['success', 'process', 'canceled'])->default('success');
            $table->timestamps();

            $table->index(['tenant_id', 'outlet_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
