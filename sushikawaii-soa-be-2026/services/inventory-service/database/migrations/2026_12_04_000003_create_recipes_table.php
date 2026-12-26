<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        //Định mức: 1 suất món cần bao nhiêu nguyên liệu
        Schema::create('recipes', function (Blueprint $table) {
            $table->id(); //ID
            $table->string('dish_id', 64); //ID món (menu_item_id bên order-service: uuid hoặc số) – KHÔNG khóa ngoại (khác database)
            $table->foreignId('item_id')->constrained('items'); //Nguyên liệu
            $table->decimal('quantity', 12, 3); //Lượng TRƯỚC sơ chế cho 1 suất (đã tính hao sơ chế)
            $table->timestamps();

            $table->unique(['dish_id', 'item_id']); //1 món không khai báo 1 nguyên liệu 2 lần
        });

        // Laravel chưa có hàm tạo CHECK → viết SQL. Chỉ chạy trên Postgres (test dùng SQLite)
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE recipes ADD CONSTRAINT recipes_quantity_positive CHECK (quantity > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('recipes');
    }
};
