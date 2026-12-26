<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Bảng món ăn + bảng lịch sử giá món ăn
return new class extends Migration
{
    public function up(): void
    {
        // 1. Món ăn – Quản lý món, giá, hình ảnh, trạng thái
        Schema::create('dishes', function (Blueprint $table) {
            $table->id();
            // restrictOnDelete: không cho xóa danh mục khi còn món
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('price');                    // giá VND, vd: 89000
            $table->unsignedInteger('stock')->default(0);        // số suất còn lại, 0 = hết (tự chuyển "Hết hàng")
            $table->string('image')->nullable();                 // ảnh tĩnh FE (/images/dishes/sushi/sushi_1.jpg) hay null → dùng ảnh của danh mục
            $table->string('status', 20)->default('available');  // available | sold_out | hidden
            $table->boolean('is_featured')->default(false);      // món nổi bật
            $table->decimal('rating', 2, 1)->nullable();         // đánh giá sao
            $table->timestamps();

            $table->index('name');
            $table->index('status');
        });

        // 2. Lịch sử giá – mỗi lần đổi giá ghi 1 dòng, giá cũ không bị mất
        Schema::create('dish_price_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dish_id')->constrained()->cascadeOnDelete(); // xóa món → xóa luôn lịch sử
            $table->unsignedInteger('old_price');
            $table->unsignedInteger('new_price');
            $table->string('changed_by', 36)->nullable();      
            $table->string('changed_by_role', 20)->nullable(); // manager 
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // Xóa theo thứ tự NGƯỢC lại: bảng con (lịch sử) trước, bảng cha (món) sau
        Schema::dropIfExists('dish_price_histories');
        Schema::dropIfExists('dishes');
    }
};