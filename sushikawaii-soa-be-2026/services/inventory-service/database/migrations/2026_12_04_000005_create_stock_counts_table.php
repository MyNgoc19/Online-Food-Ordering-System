<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        //Kết quả kiểm kê: giữ lại SỐ ĐẾM GỐC và AI ĐẾM (movement ADJUST chỉ giữ phần chênh lệch)
        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id(); //ID lần đếm
            $table->string('count_type', 20); //SHIFT (theo ca, theo mặt hàng) / PERIODIC (10 ngày, theo lô)
            $table->string('shift_code', 30)->nullable(); //Mã ca, vd 20261204-TOI (chỉ khi SHIFT)
            $table->foreignId('item_id')->constrained('items'); //Mặt hàng
            $table->unsignedBigInteger('lot_id')->nullable(); //Lô (NULL khi SHIFT) – FK ghép bên dưới
            $table->decimal('book_qty', 12, 3); //Số theo sổ TẠI counted_at
            $table->decimal('counted_qty', 12, 3); //Số đếm thực tế
            $table->unsignedBigInteger('counted_by'); //Nhân viên đếm (ID bên auth-service)
            $table->timestamp('counted_at'); //Thời điểm đếm
            $table->text('note')->nullable(); //Ghi chú
            $table->timestamps();

            // Lô phải thuộc đúng mặt hàng: (lot_id, item_id) phải có trong lots(id, item_id)
            $table->foreign(['lot_id', 'item_id'])->references(['id', 'item_id'])->on('lots');
            $table->unique(['shift_code', 'item_id']); //1 ca không đếm 1 mặt hàng 2 lần
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE stock_counts ADD CONSTRAINT stock_counts_type_valid CHECK (count_type IN ('SHIFT','PERIODIC'))");
            DB::statement("ALTER TABLE stock_counts ADD CONSTRAINT stock_counts_periodic_has_lot CHECK (count_type = 'SHIFT' OR lot_id IS NOT NULL)");
            DB::statement('ALTER TABLE stock_counts ADD CONSTRAINT stock_counts_counted_not_negative CHECK (counted_qty >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_counts');
    }
};
