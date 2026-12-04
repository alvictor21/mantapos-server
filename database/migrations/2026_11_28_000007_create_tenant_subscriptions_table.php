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
        Schema::create('tenant_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->foreign('tenant_id')->references('tenant_id')->on('tenants')->onDelete('cascade');
            $table->enum('service_type', ['trial', 'starter', 'business', 'enterprise'])->default('trial');
            $table->enum('billing_type', ['monthly', 'yearly'])->default('monthly');
            $table->string('invoice')->unique();
            $table->dateTime('invoice_date');
            $table->text('description')->nullable();
            $table->bigInteger('nominal')->comment('Nominal pembayaran faktur dalam Rupiah');
            $table->enum('payment_method', ['transfer', 'qris', 'credit_card'])->default('transfer');
            $table->enum('status', ['accepted', 'rejected', 'pending'])->default('accepted');
            $table->dateTime('active_date')->nullable();
            $table->dateTime('due_date')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_subscriptions');
    }
};
