<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        //Lưu vận đơn giao hàng GHN 
        Schema::create('deliveries', function (Blueprint $table) {
            $table->id(); //Mã vận đơn trong hệ thống
            $table->string('order_id', 50)->unique(); //Mã đơn hàng bên order-service (không khóa ngoại vì khác database)
            $table->string('ghn_order_code', 20)->unique(); //Mã vận đơn do GHN cấp
            $table->string('status', 30)->default('ready_to_pick'); //Trạng thái GHN (GhnStatusEnum)

            $table->string('to_name'); //Tên người nhận
            $table->string('to_phone', 20); //Số điện thoại người nhận
            $table->string('to_address'); //Số nhà, tên đường
            $table->string('to_ward_code', 20); //Mã phường / xã theo GHN
            $table->string('to_ward_name'); //Tên phường / xã
            $table->unsignedInteger('to_district_id'); //Mã quận / huyện theo GHN
            $table->string('to_district_name'); //Tên quận / huyện
            $table->string('to_province_name'); //Tên tỉnh / thành

            $table->unsignedInteger('cod_amount')->default(0); //Tiền shipper thu hộ (khách trả tiền mặt)
            $table->unsignedInteger('fee')->default(0); //Phí ship GHN tính
            $table->timestamp('expected_delivery_time')->nullable(); //Thời gian giao dự kiến

            $table->string('shipper_name')->nullable(); //Tên shipper (GHN gửi qua webhook)
            $table->string('shipper_phone', 20)->nullable(); //Số điện thoại shipper

            $table->timestamps(); //created_at, updated_at
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deliveries');
    }
};