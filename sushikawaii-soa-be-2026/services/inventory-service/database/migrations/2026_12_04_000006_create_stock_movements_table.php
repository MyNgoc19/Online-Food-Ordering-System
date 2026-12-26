<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        //Sổ nhập / xuất – CHỈ THÊM, không sửa, không xóa. Muốn đảo thì ghi dòng ngược dấu
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id(); //ID
            $table->foreignId('item_id')->constrained('items'); //Mặt hàng (luôn có → tính tồn theo mặt hàng không cần join lots)
            $table->unsignedBigInteger('lot_id')->nullable(); //Lô. NULL = bán vượt tồn / bù phần thiếu lô
            $table->string('type', 20); //MovementTypeEnum
            $table->decimal('quantity', 12, 3); //+ nhập / − xuất
            $table->string('order_id', 50)->nullable(); //Mã đơn bên order-service (SALE)
            $table->foreignId('count_id')->nullable()->constrained('stock_counts'); //Lần kiểm sinh ra dòng ADJUST
            $table->text('reason')->nullable(); //Lý do
            $table->unsignedBigInteger('created_by')->nullable(); //Ai thao tác (ID bên auth-service)
            $table->timestamp('created_at')->useCurrent(); //Thời điểm (không có updated_at vì không sửa)

            $table->foreign(['lot_id', 'item_id'])->references(['id', 'item_id'])->on('lots');
            $table->index(['item_id', 'created_at']); //Tính book_qty tại thời điểm kiểm kê
            $table->index(['lot_id', 'created_at']);
            $table->index('order_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_quantity_not_zero CHECK (quantity <> 0)');
            DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_type_valid
                CHECK (type IN ('RECEIPT','SALE','WASTE','ADJUST','RETURN'))");
            // Dấu số lượng phải khớp loại
            DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_sign_matches_type CHECK (
                   (type = 'RECEIPT' AND quantity > 0)
                OR (type IN ('SALE','WASTE','RETURN') AND quantity < 0)
                OR  type = 'ADJUST')");
            DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_sale_has_order
                CHECK (type <> 'SALE' OR order_id IS NOT NULL)");
            DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_reason_required
                CHECK (type NOT IN ('WASTE','ADJUST','RETURN') OR reason IS NOT NULL)");
            // Chống trừ 2 lần cho 1 đơn. NULLS NOT DISTINCT: dòng lot_id NULL cũng tính là trùng (Postgres 15+)
            DB::statement('CREATE UNIQUE INDEX stock_movements_order_unique
                ON stock_movements (order_id, item_id, lot_id, type) NULLS NOT DISTINCT WHERE order_id IS NOT NULL');
            // 1 lần kiểm không ghi điều chỉnh 2 lần
            DB::statement('CREATE UNIQUE INDEX stock_movements_count_unique
                ON stock_movements (count_id, item_id, lot_id) NULLS NOT DISTINCT WHERE count_id IS NOT NULL');
        } else {
            // SQLite (test): không có NULLS NOT DISTINCT – vẫn tạo index để chặn trùng các dòng có lô
            DB::statement('CREATE UNIQUE INDEX stock_movements_order_unique
                ON stock_movements (order_id, item_id, lot_id, type) WHERE order_id IS NOT NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
