<?php

namespace Tests\Feature;

use App\Models\Lot;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Kịch bản: nhà hàng có món Gyu Don (dish 1) = 150 g thịt bò, Salmon Sushi (dish 2) = 50 g cá hồi.
 */
class InventoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.internal.token' => 'internal-secret']);
    }

    private const STAFF = ['X-User-Role' => 'inventory', 'X-User-Id' => '7'];

    private function api(string $method, string $uri, array $data = [], array $headers = self::STAFF): TestResponse
    {
        return $this->flushHeaders()->withHeaders($headers)->json($method, "/api/ingredients/{$uri}", $data);
    }

    private function item(string $code = 'BO', string $name = 'Thịt bò'): int
    {
        return $this->api('POST', 'items', ['code' => $code, 'name' => $name, 'unit' => 'g', 'min_stock' => 500])
            ->assertCreated()->json('data.id');
    }

    private function receive(int $itemId, float $qty, string $expiry, float $cost = 280): int
    {
        return $this->api('POST', 'lots', [
            'item_id' => $itemId, 'quantity' => $qty, 'unit_cost' => $cost, 'expiry_at' => $expiry,
        ])->assertCreated()->json('data.id');
    }

    private function remaining(int $lotId): float
    {
        return Lot::find($lotId)->remaining;
    }

    private function consume(string $orderId, array $items): TestResponse
    {
        // Gọi đúng như order-service: Bearer SERVICE_INTERNAL_TOKEN, items[{menu_item_id, quantity}]
        $items = array_map(fn ($i) => ['menu_item_id' => (string) $i['dish_id'], 'quantity' => $i['quantity']], $items);

        return $this->flushHeaders()->withToken('internal-secret')
            ->postJson('/api/v1/internal/inventory/deduct', ['order_id' => $orderId, 'items' => $items]);
    }

    // ===== Nhập lô =====

    public function test_two_receipts_of_same_item_are_two_lots(): void
    {
        $beef = $this->item();
        $lot1 = $this->receive($beef, 1000, now()->addDays(2)->toDateTimeString());
        $lot2 = $this->receive($beef, 1000, now()->addDays(3)->toDateTimeString(), 300);

        $this->assertNotSame($lot1, $lot2);
        $this->assertSame('BO-'.now()->format('Ymd').'-02', Lot::find($lot2)->lot_code);
        // Mỗi lô 1 dòng RECEIPT, remaining = SUM sổ
        $this->assertSame(1000.0, $this->remaining($lot1));
        $this->assertDatabaseHas('stock_movements', ['lot_id' => $lot1, 'type' => 'RECEIPT', 'quantity' => 1000]);
        $this->api('GET', 'items')->assertJsonPath('data.0.stock', 2000);
    }

    public function test_expiry_must_be_after_receipt(): void
    {
        $beef = $this->item();
        $this->api('POST', 'lots', ['item_id' => $beef, 'quantity' => 1, 'unit_cost' => 1, 'expiry_at' => now()->subDay()->toDateTimeString()])
            ->assertStatus(422)->assertJsonValidationErrors('expiry_at');
    }

    // ===== Trừ kho theo đơn =====

    public function test_consume_uses_fefo_across_lots_and_merges_dishes(): void
    {
        $beef = $this->item();
        $soon = $this->receive($beef, 200, now()->addDay()->toDateTimeString());     // hết hạn sớm
        $later = $this->receive($beef, 1000, now()->addDays(3)->toDateTimeString());
        $this->api('PUT', 'recipes/1', ['items' => [['item_id' => $beef, 'quantity' => 150]]])->assertOk();
        $this->api('PUT', 'recipes/3', ['items' => [['item_id' => $beef, 'quantity' => 50]]])->assertOk();

        // 2 Gyu Don (300 g) + 1 món 3 (50 g) = 350 g bò → gộp 1 nhu cầu
        $this->consume('ORD-1', [['dish_id' => 1, 'quantity' => 2], ['dish_id' => 3, 'quantity' => 1]])
            ->assertOk()->assertJsonPath('msg', 'Đã trừ kho.');

        $this->assertSame(0.0, $this->remaining($soon));   // lô hết hạn sớm bị trừ hết trước
        $this->assertSame(850.0, $this->remaining($later)); // phần còn lại 150 g lấy từ lô sau
        $this->assertSame('DEPLETED', Lot::find($soon)->status->value);
        $this->assertSame(2, StockMovement::where('order_id', 'ORD-1')->count()); // 1 dòng / lô
    }

    public function test_consume_is_idempotent(): void
    {
        $beef = $this->item();
        $lot = $this->receive($beef, 1000, now()->addDays(2)->toDateTimeString());
        $this->api('PUT', 'recipes/1', ['items' => [['item_id' => $beef, 'quantity' => 150]]]);

        $this->consume('ORD-1', [['dish_id' => 1, 'quantity' => 1]])->assertOk();
        $this->consume('ORD-1', [['dish_id' => 1, 'quantity' => 1]])->assertOk()
            ->assertJsonPath('data.already_processed', true);

        $this->assertSame(850.0, $this->remaining($lot)); // chỉ trừ 1 lần
    }

    public function test_oversold_records_unlotted_sale_without_failing(): void
    {
        $beef = $this->item();
        $lot = $this->receive($beef, 100, now()->addDays(2)->toDateTimeString());
        $this->api('PUT', 'recipes/1', ['items' => [['item_id' => $beef, 'quantity' => 150]]]);

        $this->consume('ORD-1', [['dish_id' => 1, 'quantity' => 1]])
            ->assertOk()
            ->assertJsonPath('msg', 'Đã trừ kho – có nguyên liệu bán vượt tồn. Có 1 nguyên liệu sắp hết.')
            ->assertJsonPath('data.oversold.0.quantity', 50);

        $this->assertSame(0.0, $this->remaining($lot));
        $this->assertDatabaseHas('stock_movements', ['lot_id' => null, 'type' => 'SALE', 'quantity' => -50, 'order_id' => 'ORD-1']);
        $this->api('GET', 'alerts')->assertJsonPath('data.oversold.0.quantity', -50);
    }

    public function test_expired_lots_are_not_sold(): void
    {
        $beef = $this->item();
        $lot = $this->receive($beef, 1000, now()->addHour()->toDateTimeString());
        $this->api('PUT', 'recipes/1', ['items' => [['item_id' => $beef, 'quantity' => 150]]]);
        $this->travel(2)->hours(); // lô đã quá hạn

        $this->consume('ORD-1', [['dish_id' => 1, 'quantity' => 1]])->assertOk()->assertJsonPath('data.oversold.0.quantity', 150);
        $this->assertSame(1000.0, $this->remaining($lot));
    }

    public function test_alarm_when_stock_falls_to_min_stock(): void
    {
        $beef = $this->item(); // min_stock = 500 g
        $lot = $this->receive($beef, 1000, now()->addDays(2)->toDateTimeString());
        $this->api('PUT', 'recipes/1', ['items' => [['item_id' => $beef, 'quantity' => 150]]]);

        // Còn 1000 - 300 = 700 g > 500 → chưa báo động
        $this->consume('ORD-1', [['dish_id' => 1, 'quantity' => 2]])->assertJsonPath('data.low_stock', []);

        // Còn 700 - 300 = 400 g <= 500 → báo động SẮP HẾT
        $this->consume('ORD-2', [['dish_id' => 1, 'quantity' => 2]])
            ->assertJsonPath('msg', 'Đã trừ kho. Có 1 nguyên liệu sắp hết.')
            ->assertJsonPath('data.low_stock.0.level', 'LOW')
            ->assertJsonPath('data.low_stock.0.stock', 400);

        // Hủy hết phần còn lại → ĐÃ HẾT
        $this->api('POST', "lots/{$lot}/waste", ['quantity' => 400, 'reason' => 'Hỏng'])
            ->assertJsonPath('msg', 'Đã ghi hủy hàng. Cảnh báo: Thịt bò đã hết (còn 0 g).');
        $this->api('GET', 'alerts')->assertJsonPath('data.low_stock.0.level', 'OUT');
    }

    public function test_dish_without_recipe_is_reported(): void
    {
        $this->consume('ORD-1', [['dish_id' => 99, 'quantity' => 1]])
            ->assertOk()->assertJsonPath('data.dishes_without_recipe', ['99']);
    }

    public function test_deduct_matches_order_service_contract(): void
    {
        $beef = $this->item();
        $this->receive($beef, 1000, now()->addDays(2)->toDateTimeString());
        $menuItemId = '9b2f6c1e-4d7a-4a0e-9c31-5f1e2d3c4b5a'; // order-service dùng uuid cho món
        $this->api('PUT', "recipes/{$menuItemId}", ['items' => [['item_id' => $beef, 'quantity' => 150]]])->assertOk();

        $this->flushHeaders()->withToken('internal-secret')->postJson('/api/v1/internal/inventory/deduct', [
            'order_id' => 'f0e1d2c3-b4a5-4697-8899-aabbccddeeff',
            'items' => [['menu_item_id' => $menuItemId, 'quantity' => 2]],
        ])->assertOk()
            ->assertJsonPath('status', 'SUCCESS') // order-service đọc khóa này
            ->assertJsonPath('data.movements.0.quantity', -300);
    }

    public function test_deduct_requires_internal_token(): void
    {
        $this->flushHeaders()->postJson('/api/v1/internal/inventory/deduct', ['order_id' => 'X', 'items' => [['menu_item_id' => '1', 'quantity' => 1]]])
            ->assertForbidden();
        $this->flushHeaders()->withToken('sai')->postJson('/api/v1/internal/inventory/deduct', [])->assertForbidden();
    }

    public function test_alarm_when_less_than_5_left_even_without_min_stock(): void
    {
        $roe = $this->api('POST', 'items', ['code' => 'TRUNG-CA', 'name' => 'Trứng cá hồi', 'unit' => 'cai'])->json('data.id'); // không đặt min_stock
        $lot = $this->receive($roe, 10, now()->addDays(2)->toDateTimeString());

        $this->api('POST', "lots/{$lot}/waste", ['quantity' => 5, 'reason' => 'Vỡ'])->assertJsonPath('msg', 'Đã ghi hủy hàng.'); // còn 5 → chưa báo
        $this->api('POST', "lots/{$lot}/waste", ['quantity' => 1, 'reason' => 'Vỡ'])
            ->assertJsonPath('msg', 'Đã ghi hủy hàng. Cảnh báo: Trứng cá hồi sắp hết (còn 4 cai).'); // còn 4 < 5 → báo
    }

    // ===== Hủy / trả =====

    public function test_waste_requires_reason_and_enough_stock(): void
    {
        $beef = $this->item();
        $lot = $this->receive($beef, 100, now()->addDays(2)->toDateTimeString());

        $this->api('POST', "lots/{$lot}/waste", ['quantity' => 30])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->api('POST', "lots/{$lot}/waste", ['quantity' => 200, 'reason' => 'Hỏng'])->assertStatus(409);
        $this->api('POST', "lots/{$lot}/waste", ['quantity' => 30, 'reason' => 'Rơi xuống sàn'], ['X-User-Role' => 'kitchen', 'X-User-Id' => '9'])
            ->assertOk();

        $this->assertSame(70.0, $this->remaining($lot));
        $this->assertDatabaseHas('stock_movements', ['type' => 'WASTE', 'quantity' => -30, 'created_by' => 9]);
    }

    public function test_kitchen_cannot_receive_or_see_reports(): void
    {
        $kitchen = ['X-User-Role' => 'kitchen', 'X-User-Id' => '9'];
        $this->api('POST', 'lots', [], $kitchen)->assertForbidden();
        $this->api('GET', 'reports/shrinkage?from=2026-12-01&to=2026-12-31', [], $kitchen)->assertForbidden();
        $this->api('GET', 'items', [], ['X-User-Role' => 'customer'])->assertForbidden();
        $this->api('GET', 'items', [], [])->assertUnauthorized();
    }

    // ===== Kiểm kê =====

    public function test_periodic_count_adjusts_that_lot_and_keeps_original_count(): void
    {
        $beef = $this->item();
        $lot = $this->receive($beef, 1000, now()->addDays(2)->toDateTimeString());

        $this->api('POST', 'counts', ['count_type' => 'PERIODIC', 'lot_id' => $lot, 'counted_qty' => 960])
            ->assertCreated()->assertJsonPath('msg', 'Đã ghi kiểm kê – chênh lệch -40.');

        $this->assertDatabaseHas('stock_counts', ['lot_id' => $lot, 'book_qty' => 1000, 'counted_qty' => 960, 'counted_by' => 7]);
        $this->assertDatabaseHas('stock_movements', ['lot_id' => $lot, 'type' => 'ADJUST', 'quantity' => -40]);
        $this->assertSame(960.0, $this->remaining($lot));
    }

    public function test_shift_count_clears_oversold_and_spreads_shortage_fefo(): void
    {
        $beef = $this->item();
        $soon = $this->receive($beef, 100, now()->addDay()->toDateTimeString());
        $later = $this->receive($beef, 500, now()->addDays(3)->toDateTimeString());
        $this->api('PUT', 'recipes/1', ['items' => [['item_id' => $beef, 'quantity' => 150]]]);
        // Bán 5 suất = 750 g nhưng sổ chỉ có 600 → 150 g bán vượt tồn
        $this->consume('ORD-1', [['dish_id' => 1, 'quantity' => 5]]);
        $this->assertSame(-150.0, StockMovement::whereNull('lot_id')->sum('quantity') + 0.0);

        // Nhân viên phát hiện quên ghi 1 phiếu nhập 400 g → nhập bổ sung
        $missing = $this->receive($beef, 400, now()->addDays(4)->toDateTimeString());
        // Sổ: 600 + 400 − 750 = 250. Đếm thực tế: 230 → thiếu 20
        $this->api('POST', 'counts', ['count_type' => 'SHIFT', 'shift_code' => '20261204-TOI', 'item_id' => $beef, 'counted_qty' => 230])
            ->assertCreated()->assertJsonPath('data.book_qty', 250);

        // Phần không lô về 0, các lô cộng lại = số đếm
        $this->assertSame(0.0, StockMovement::whereNull('lot_id')->sum('quantity') + 0.0);
        $this->assertSame(230.0, $this->remaining($soon) + $this->remaining($later) + $this->remaining($missing));
        // Tổng sổ của mặt hàng = số đếm
        $this->api('GET', 'items')->assertJsonPath('data.0.stock', 230);

        // Ca này đã kiểm mặt hàng → không kiểm lần 2
        $this->api('POST', 'counts', ['count_type' => 'SHIFT', 'shift_code' => '20261204-TOI', 'item_id' => $beef, 'counted_qty' => 230])
            ->assertStatus(409);
    }

    public function test_shift_count_surplus_goes_to_newest_lot(): void
    {
        $beef = $this->item();
        $old = $this->receive($beef, 500, now()->addDay()->toDateTimeString());
        $new = $this->receive($beef, 500, now()->addDays(3)->toDateTimeString());

        $this->api('POST', 'counts', ['count_type' => 'SHIFT', 'shift_code' => 'CA1', 'item_id' => $beef, 'counted_qty' => 1010])->assertCreated();

        $this->assertSame(500.0, $this->remaining($old));
        $this->assertSame(510.0, $this->remaining($new)); // dư được phép vượt qty_in
    }

    // ===== Báo cáo hao hụt =====

    public function test_shrinkage_report(): void
    {
        $beef = $this->item();
        $lot = $this->receive($beef, 2000, now()->addDays(3)->toDateTimeString(), 300);
        $this->api('PUT', 'recipes/1', ['items' => [['item_id' => $beef, 'quantity' => 167]]]);
        $this->consume('ORD-1', [['dish_id' => 1, 'quantity' => 10]]);                    // dùng 1670
        $this->api('POST', "lots/{$lot}/waste", ['quantity' => 100, 'reason' => 'Hết hạn']); // hủy 100
        $this->api('POST', 'counts', ['count_type' => 'PERIODIC', 'lot_id' => $lot, 'counted_qty' => 180]); // sổ 230 → mất 50

        $today = now()->toDateString();
        $this->api('GET', "reports/shrinkage?from={$today}&to={$today}")
            ->assertOk()
            ->assertJsonPath('data.0.used', 1670)
            ->assertJsonPath('data.0.waste', 100)
            ->assertJsonPath('data.0.unexplained', 50)
            ->assertJsonPath('data.0.loss_rate', 8.24)       // 150 / 1820
            ->assertJsonPath('data.0.loss_value', 45000);    // 150 g × 300
    }

    public function test_reconcile_command_reports_ok(): void
    {
        $beef = $this->item();
        $this->receive($beef, 100, now()->addDay()->toDateTimeString());

        $this->artisan('stock:reconcile')->expectsOutput('Tất cả lô khớp sổ.')->assertSuccessful();
    }

    public function test_movements_history_and_all_recipes(): void
    {
        $beef = $this->item();
        $lot = $this->receive($beef, 1000, now()->addDays(2)->toDateTimeString());
        $this->api('POST', "lots/{$lot}/waste", ['quantity' => 10, 'reason' => 'Rơi']);
        $this->api('PUT', 'recipes/7', ['items' => [['item_id' => $beef, 'quantity' => 150]]]);

        $this->api('GET', 'movements?type=WASTE')->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.item_name', 'Thịt bò')
            ->assertJsonPath('data.0.lot_code', Lot::find($lot)->lot_code);
        $this->api('GET', 'recipes')->assertOk()->assertJsonPath('data.0.dish_id', '7');
    }
}
