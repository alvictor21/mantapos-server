<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * order_id mengikuti format ORD-{outlet_id}-{tanggal}-{jam} sehingga
     * kolom lama (string 8) harus diperbesar. customer_name ditambahkan
     * karena nama pelanggan bersifat opsional saat transaksi POS.
     */
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropForeign(['order_id']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('order_id', 64)->change();
            $table->string('customer_name')->nullable()->after('customer_id');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('order_id', 64)->change();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreign('order_id')
                ->references('order_id')
                ->on('orders')
                ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropForeign(['order_id']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('customer_name');
            $table->string('order_id', 8)->change();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('order_id', 8)->change();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreign('order_id')
                ->references('order_id')
                ->on('orders')
                ->onDelete('cascade');
        });
    }
};
