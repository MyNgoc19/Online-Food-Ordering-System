<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        //Phiếu giữ suất theo ĐƠN HÀNG – giúp reserve / release gọi lại nhiều lần vẫn an toàn (Saga)
        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->id();
            $table->string('order_id', 50)->unique(); //Mã đơn bên order-service – 1 đơn chỉ 1 phiếu
            $table->json('items'); //[{"id": 5, "qty": 2}] – số suất đã giữ, release trả đúng theo đây
            $table->string('status', 20); //RESERVED (đang giữ) / RELEASED (đã trả)
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_reservations');
    }
};
