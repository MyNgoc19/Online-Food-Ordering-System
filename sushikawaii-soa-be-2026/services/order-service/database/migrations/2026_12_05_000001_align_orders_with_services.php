<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 1. menu_item_id: restaurant-service dùng id SỐ cho món (không phải uuid) → đổi sang bigint
 * 2. order_items.item_name: code chỉ ghi item_name_snapshot → cho item_name được NULL (trước đây insert bị lỗi NOT NULL)
 * 3. orders: thêm địa chỉ theo mã GHN (delivery-service cần để tính phí / tạo vận đơn) + hạn thanh toán
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex(['menu_item_id']);
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('menu_item_id');
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('menu_item_id')->default(0)->index(); //id món bên restaurant-service
            $table->string('item_name')->nullable()->change();
        });

        Schema::table('order_cart_items', function (Blueprint $table) {
            $table->dropUnique(['customer_id', 'menu_item_id']);
            $table->dropIndex(['menu_item_id']);
        });
        Schema::table('order_cart_items', function (Blueprint $table) {
            $table->dropColumn('menu_item_id');
        });
        Schema::table('order_cart_items', function (Blueprint $table) {
            $table->unsignedBigInteger('menu_item_id')->default(0)->index();
            $table->unique(['customer_id', 'menu_item_id']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('to_ward_code', 20)->nullable();      //Mã phường theo GHN
            $table->string('to_ward_name')->nullable();
            $table->unsignedInteger('to_district_id')->nullable(); //Mã quận theo GHN
            $table->string('to_district_name')->nullable();
            $table->string('to_province_name')->nullable();
            $table->timestamp('payment_expires_at')->nullable();  //Quá hạn chưa trả tiền → tự hủy, trả suất
        });

    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['to_ward_code', 'to_ward_name', 'to_district_id', 'to_district_name', 'to_province_name', 'payment_expires_at']);
        });
    }
};
