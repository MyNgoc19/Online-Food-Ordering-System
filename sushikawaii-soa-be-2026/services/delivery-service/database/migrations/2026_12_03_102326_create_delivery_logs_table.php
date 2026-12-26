<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        //Lịch sử mọi việc xảy ra với vận đơn 
        Schema::create('delivery_logs', function (Blueprint $table) {
            $table->id(); //Mã dòng nhật ký
            $table->foreignId('delivery_id')->constrained()->cascadeOnDelete(); //Thuộc vận đơn nào 
            $table->string('event', 30); //Loại sự kiện: CREATED, STATUS_CHANGED, CANCELLED (DeliveryEventEnum)
            $table->string('ghn_status', 30)->nullable(); //Trạng thái GHN tại thời điểm đó
            $table->text('message')->nullable(); //Lý do
            $table->timestamp('happened_at'); //Thời điểm xảy ra lấy từ GHN nếu là webhook
            $table->timestamps(); //created_at, updated_at

            //GHN có thể gửi trùng 1 webhook → trùng (vận đơn, trạng thái, thời điểm) thì không lưu thêm
            $table->unique(['delivery_id', 'ghn_status', 'happened_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_logs');
    }
};