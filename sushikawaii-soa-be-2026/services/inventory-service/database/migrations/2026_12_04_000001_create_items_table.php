<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        //Danh mục mặt hàng (nguyên liệu)
        Schema::create('items', function (Blueprint $table) {
            $table->id(); //ID mặt hàng
            $table->string('code', 30)->unique(); //Mã mặt hàng, vd BO-UC
            $table->string('name'); //Tên mặt hàng
            $table->string('unit', 10); //Đơn vị cơ sở: g, ml, cai – phải trùng đơn vị trong recipes.quantity
            $table->decimal('min_stock', 12, 3)->default(0); //Tồn tối thiểu, dưới mức này thì cảnh báo
            $table->boolean('is_active')->default(true); //Còn sử dụng hay không
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
