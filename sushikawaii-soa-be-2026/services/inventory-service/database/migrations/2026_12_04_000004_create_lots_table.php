<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        //Từng lô nhập: cùng mặt hàng nhưng khác ngày nhập / hạn / giá → khác lô
        Schema::create('lots', function (Blueprint $table) {
            $table->id(); //ID lô
            $table->string('lot_code', 50)->unique(); //Mã lô nội bộ, vd BO-UC-20261204-01
            $table->string('supplier_lot_code', 50)->nullable(); //Mã lô phía NCC (dùng khi NCC báo thu hồi)
            $table->foreignId('item_id')->constrained('items'); //Mặt hàng
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers'); //NCC, NULL nếu mua lẻ
            $table->decimal('qty_in', 12, 3); //Số lượng nhập ban đầu (chỉ để xem)
            $table->decimal('remaining', 12, 3); //Số còn lại = SUM(stock_movements.quantity của lô)
            $table->decimal('unit_cost', 12, 2); //Giá vốn / 1 đơn vị cơ sở
            $table->timestamp('received_at'); //Thời điểm nhập
            $table->timestamp('expiry_at'); //Hạn sử dụng (tính tới giờ – cá sashimi tính theo giờ)
            $table->string('status', 20)->default('ACTIVE'); //LotStatusEnum
            $table->unsignedBigInteger('created_by')->nullable(); //Ai nhập (ID bên auth-service, không FK)
            $table->timestamps();

            $table->unique(['id', 'item_id']); //Để bảng khác dùng khóa ngoại ghép (lot_id, item_id)
            $table->index(['item_id', 'status', 'expiry_at']); //Tìm lô theo FEFO
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE lots ADD CONSTRAINT lots_remaining_not_negative CHECK (remaining >= 0)');
            DB::statement('ALTER TABLE lots ADD CONSTRAINT lots_qty_in_positive CHECK (qty_in > 0)');
            DB::statement("ALTER TABLE lots ADD CONSTRAINT lots_status_valid CHECK (status IN ('ACTIVE','DEPLETED'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lots');
    }
};
