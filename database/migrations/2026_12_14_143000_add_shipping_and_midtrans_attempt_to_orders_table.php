<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('shipping_courier', 50)
                ->nullable()
                ->after('payment_method');
            $table->string('midtrans_order_id', 100)
                ->nullable()
                ->index()
                ->after('midtrans_transaction_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['midtrans_order_id']);
            $table->dropColumn(['shipping_courier', 'midtrans_order_id']);
        });
    }
};
