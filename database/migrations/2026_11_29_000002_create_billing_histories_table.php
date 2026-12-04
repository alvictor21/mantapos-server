<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Riwayat faktur & tagihan pembayaran langganan, diisolasi per tenant.
     */
    public function up(): void
    {
        Schema::create('billing_histories', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->comment('Pengenal tenant pemilik faktur/tagihan');
            $table->foreign('tenant_id')->references('tenant_id')->on('tenants')->onDelete('cascade');
            $table->string('invoice_number')->unique()->comment('Nomor faktur / tagihan');
            $table->string('service_type')->comment('Paket layanan: trial, starter, business, professional, enterprise');
            $table->enum('billing_type', ['monthly', 'yearly'])->default('monthly');
            $table->bigInteger('nominal')->comment('Total tagihan dalam Rupiah');
            $table->enum('payment_method', ['simulation', 'transfer', 'qris', 'credit_card'])->default('simulation');
            $table->enum('status', ['paid', 'pending', 'failed'])->default('paid')
                ->comment('paid = faktur lunas, pending = tagihan belum dibayar, failed = pembayaran gagal');
            $table->dateTime('invoice_date');
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'invoice_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('billing_histories');
    }
};
