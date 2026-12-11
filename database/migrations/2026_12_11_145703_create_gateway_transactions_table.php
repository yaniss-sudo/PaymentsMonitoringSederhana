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
    Schema::create('gateway_transactions', function (Blueprint $table) {
        $table->id();
        $table->string('trx_id')->unique();        // ID unik dari Payment Gateway (mis. TRX-XXXX)
        $table->string('order_code');              // Kode pesanan dari toko (port 8080)
        $table->string('customer_name')->nullable();
        $table->string('package_name')->nullable();
        $table->unsignedInteger('amount');         // Nominal tagihan (Rp)
        $table->string('status')->default('PENDING'); // PENDING, SETTLED, EXPIRED
        $table->string('callback_url');            // URL webhook toko (http://127.0.0.1:8080/api/payment/webhook)
        $table->timestamp('paid_at')->nullable();
        $table->timestamps();
    });
}

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('gateway_transactions');
    }
};
