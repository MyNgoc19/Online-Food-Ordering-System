<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Luồng đặt hàng – Http::fake giả lập restaurant / delivery / payment / inventory.
 * Món 1 = Ebi Sushi 60.000đ, món 2 = Salmon Roll 90.000đ, phí ship 20.000đ.
 */
class OrderFlowTest extends TestCase
{
    use RefreshDatabase;

    private const CUSTOMER = 'a7fd7e54-f10a-4b79-9f38-c631c7d451ed';

    private array $fakes = [];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.auth.url' => 'http://auth',
            'services.restaurant.url' => 'http://restaurant',
            'services.delivery.url' => 'http://delivery',
            'services.payment.url' => 'http://payment',
            'services.inventory.url' => 'http://inventory',
            'services.internal.token' => 'secret',
        ]);

        // Mặc định: mọi service đều chạy tốt
        $this->fakes = [
            // Token "<role>-token" → đăng nhập với vai trò đó
            'auth/internal/verify' => fn (Request $r) => Http::response(['code' => 200, 'success' => true, 'data' => [
                'id' => self::CUSTOMER,
                'role' => str_replace('Bearer ', '', explode('-', $r->header('Authorization')[0])[0]),
            ]]),
            'delivery/internal/deliveries' => Http::response(['data' => ['ghn_order_code' => 'GHN123']], 201),
            'delivery/api/deliveries/fee' => Http::response(['data' => ['fee' => 20000]]),
            'restaurant/internal/dishes/reserve' => Http::response(['data' => [
                ['id' => 1, 'name' => 'Ebi Sushi', 'price' => 60000],
                ['id' => 2, 'name' => 'Salmon Roll', 'price' => 90000],
            ]]),
            'restaurant/internal/dishes/release' => Http::response(['msg' => 'Đã trả suất.']),
            'payment/api/internal/payments' => Http::response(['data' => ['payment_url' => 'https://sandbox.vnpayment.vn/pay?x=1']], 201),
            'payment/api/internal/refunds' => Http::response(['data' => ['refund_ref' => '0d7f3c2e-1111-4c5b-9a1e-123456789abc', 'status' => 'PROCESSING']], 201),
            'inventory/api/v1/internal/inventory/deduct' => Http::response(['status' => 'SUCCESS', 'data' => ['oversold' => []]]),
        ];
    }

    private function fake(array $override = []): void
    {
        Http::fake([...$this->fakes, ...$override]); // cùng key → override thay giá trị mặc định
    }

    private function placeOrder(array $override = []): \Illuminate\Testing\TestResponse
    {
        return $this->withToken('customer-token')->postJson('/api/orders', [
            'items' => [['menu_item_id' => 1, 'quantity' => 2], ['menu_item_id' => 2, 'quantity' => 1]],
            'delivery_address' => '240 Lê Văn Lương',
            'to_ward_code' => '20308', 'to_ward_name' => 'Phường Tân Hưng',
            'to_district_id' => 1449, 'to_district_name' => 'Quận 7', 'to_province_name' => 'Hồ Chí Minh',
            'recipient_name' => 'Nguyễn Văn A', 'recipient_phone' => '0901234567',
            ...$override,
        ]);
    }

    private function paymentResult(string $orderId, string $status, string $amount = '230000.00'): \Illuminate\Testing\TestResponse
    {
        return $this->withToken('secret')->postJson('/api/internal/orders/payment-result', [
            'order_id' => $orderId, 'payment_status' => $status, 'amount' => $amount,
        ]);
    }

    private function sent(string $urlPart): int
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), $urlPart))->count();
    }

    // ===== Đặt hàng =====

    public function test_place_order_reserves_then_creates_payment(): void
    {
        $this->fake();

        $res = $this->placeOrder()->assertCreated()
            ->assertJsonPath('data.payment.payment_url', 'https://sandbox.vnpayment.vn/pay?x=1');
        $order = Order::with('items')->find($res->json('data.order.id'));

        // Giá lấy từ kết quả GIỮ SUẤT: 2×60.000 + 90.000 + ship 20.000
        $this->assertSame('230000.00', (string) $order->total_amount);
        $this->assertSame('PENDING_PAYMENT', $order->status);
        $this->assertNotNull($order->payment_expires_at);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'dishes/reserve')
            && $r['order_id'] === $order->id && $r['items'][0] === ['id' => 1, 'qty' => 2]);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'internal/payments')
            && $r->header('Idempotency-Key')[0] === 'payment-'.$order->id);
    }

    public function test_sold_out_rejects_order_without_payment(): void
    {
        $this->fake(['restaurant/internal/dishes/reserve' => Http::response(['message' => 'Không đặt được: Ebi Sushi (không đủ suất)'], 409)]);

        $this->placeOrder()->assertStatus(409)->assertJsonPath('message', 'Không đặt được: Ebi Sushi (không đủ suất)');

        $this->assertSame(0, Order::count());
        $this->assertSame(0, $this->sent('internal/payments')); // chưa đụng tới tiền
        $this->assertSame(0, $this->sent('dishes/release'));     // restaurant từ chối cả đơn → không cần bù trừ
    }

    public function test_reserve_timeout_releases_to_be_safe(): void
    {
        $this->fake(['restaurant/internal/dishes/reserve' => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout')]);

        $this->placeOrder()->assertStatus(503);

        $this->assertSame(1, $this->sent('dishes/release')); // không biết đã giữ chưa → trả suất cho chắc
        $this->assertSame(0, Order::count());
    }

    public function test_payment_creation_failure_cancels_order_and_releases(): void
    {
        $this->fake(['payment/api/internal/payments' => Http::response(['message' => 'boom'], 500)]);

        $this->placeOrder()->assertStatus(503);

        $order = Order::first();
        $this->assertSame('CANCELLED', $order->status);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'dishes/release') && $r['order_id'] === $order->id);
    }

    // ===== Kết quả thanh toán =====

    public function test_paid_confirms_and_consumes_inventory_once(): void
    {
        $this->fake();
        $id = $this->placeOrder()->json('data.order.id');

        $this->paymentResult($id, 'PAID')->assertOk();
        $this->paymentResult($id, 'PAID')->assertOk()->assertJsonPath('data.message', 'Đơn đã được xác nhận trước đó.');

        $order = Order::find($id);
        $this->assertSame('CONFIRMED', $order->status);
        $this->assertSame('DEDUCTED', $order->inventory_status);
        $this->assertSame(1, $this->sent('inventory/deduct'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'inventory/deduct')
            && $r['items'] === [['menu_item_id' => '1', 'quantity' => 2], ['menu_item_id' => '2', 'quantity' => 1]]);
    }

    public function test_inventory_down_marks_failed_and_manager_can_retry(): void
    {
        $this->fake(['inventory/api/v1/internal/inventory/deduct' => Http::sequence()
            ->push(['message' => 'down'], 503)
            ->push(['status' => 'SUCCESS', 'data' => []])]);
        $id = $this->placeOrder()->json('data.order.id');

        $this->paymentResult($id, 'PAID')->assertOk(); // tiền đã nhận → vẫn trả 200 cho payment-service
        $this->assertSame('CONFIRMED', Order::find($id)->status);
        $this->assertSame('FAILED', Order::find($id)->inventory_status);

        // Quản lý bấm "Trừ kho lại"
        $this->withToken('manager-token')->postJson("/api/orders/manage/{$id}/retry-inventory")->assertOk();
        $this->assertSame('DEDUCTED', Order::find($id)->inventory_status);
    }

    public function test_payment_failed_cancels_and_releases(): void
    {
        $this->fake();
        $id = $this->placeOrder()->json('data.order.id');

        $this->paymentResult($id, 'FAILED')->assertOk();

        $this->assertSame('CANCELLED', Order::find($id)->status);
        $this->assertSame(1, $this->sent('dishes/release'));
    }

    public function test_wrong_amount_is_rejected(): void
    {
        $this->fake();
        $id = $this->placeOrder()->json('data.order.id');

        $this->paymentResult($id, 'PAID', '1000.00')->assertStatus(409);
        $this->assertSame('PENDING_PAYMENT', Order::find($id)->status);
    }

    // ===== Quá hạn + tiền về trễ =====

    public function test_expired_order_is_cancelled_and_late_payment_is_refunded(): void
    {
        $this->fake();
        $id = $this->placeOrder()->json('data.order.id');

        $this->travel(16)->minutes();
        $this->artisan('orders:expire-unpaid')->expectsOutput('Đã hủy 1 đơn quá hạn thanh toán.');
        $this->assertSame('CANCELLED', Order::find($id)->status);
        $this->assertSame(1, $this->sent('dishes/release'));

        // VNPAY báo đã trả tiền SAU khi đơn bị hủy → bù trừ: hoàn tiền
        $this->paymentResult($id, 'PAID')->assertOk()
            ->assertJsonPath('data.message', 'Đơn đã hủy trước khi nhận được tiền – đang hoàn tiền.');

        $order = Order::find($id);
        $this->assertSame('CANCELLED', $order->status);
        $this->assertSame('PROCESSING', $order->refund_status_snapshot);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'internal/refunds')
            && $r->header('Idempotency-Key')[0] === 'order-refund-'.$id);
        $this->assertSame(0, $this->sent('inventory/deduct')); // đơn hủy → không trừ nguyên liệu
    }

    // ===== Khách hủy =====

    public function test_customer_cancel_after_payment_refunds_and_releases(): void
    {
        $this->fake();
        $id = $this->placeOrder()->json('data.order.id');
        $this->paymentResult($id, 'PAID');

        $this->withToken('customer-token')->postJson("/api/orders/{$id}/cancel", ['reason' => 'Đặt nhầm món'])->assertOk();

        $order = Order::find($id);
        $this->assertSame('CANCELLED', $order->status);
        $this->assertSame('0d7f3c2e-1111-4c5b-9a1e-123456789abc', $order->refund_reference);
        $this->assertSame(1, $this->sent('internal/refunds'));
        $this->assertSame(1, $this->sent('dishes/release'));

        // Bấm hủy lần 2 → không hoàn tiền lại
        $this->withToken('customer-token')->postJson("/api/orders/{$id}/cancel")->assertOk();
        $this->assertSame(1, $this->sent('internal/refunds'));
    }

    public function test_customer_cannot_cancel_while_preparing(): void
    {
        $this->fake();
        $id = $this->placeOrder()->json('data.order.id');
        $this->paymentResult($id, 'PAID');
        $this->withToken('secret')->patchJson("/api/internal/orders/{$id}/status", ['status' => 'PREPARING'])->assertOk();

        $this->withToken('customer-token')->postJson("/api/orders/{$id}/cancel")
            ->assertStatus(409)->assertJsonPath('message', 'Đơn đang được chuẩn bị, không thể hủy.');
    }

    public function test_restaurant_cancel_while_preparing_refunds_but_keeps_ingredients_used(): void
    {
        $this->fake();
        $id = $this->placeOrder()->json('data.order.id');
        $this->paymentResult($id, 'PAID');
        $this->withToken('secret')->patchJson("/api/internal/orders/{$id}/status", ['status' => 'PREPARING']);

        $this->withToken('secret')->patchJson("/api/internal/orders/{$id}/status", ['status' => 'CANCELLED', 'reason' => 'Hết cá hồi'])->assertOk();

        $this->assertSame('CANCELLED', Order::find($id)->status);
        $this->assertSame(1, $this->sent('internal/refunds'));
        $this->assertSame(1, $this->sent('dishes/release'));
    }

    // ===== Màn hình nhân viên =====

    public function test_kitchen_flow_creates_ghn_delivery_when_ready(): void
    {
        $this->fake();
        $id = $this->placeOrder()->json('data.order.id');
        $this->paymentResult($id, 'PAID');

        $this->withToken('kitchen-token')->getJson('/api/orders/manage?status=CONFIRMED')
            ->assertOk()->assertJsonPath('data.data.0.id', $id);

        $this->withToken('kitchen-token')->patchJson("/api/orders/manage/{$id}/status", ['status' => 'PREPARING'])->assertOk();
        $this->withToken('kitchen-token')->patchJson("/api/orders/manage/{$id}/status", ['status' => 'CANCELLED'])->assertForbidden();
        $this->withToken('kitchen-token')->patchJson("/api/orders/manage/{$id}/status", ['status' => 'READY'])->assertOk();

        $this->assertSame('READY', Order::find($id)->status);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'internal/deliveries')
            && $r['order_id'] === $id && $r['to_ward_code'] === '20308' && $r['items'][0]['name'] === 'Ebi Sushi');

        // GHN giao xong → delivery-service báo về → COMPLETED
        $this->withToken('secret')->postJson('/api/internal/orders/delivery-status', ['order_id' => $id, 'delivery_status' => 'DELIVERED'])->assertOk();
        $this->assertSame('COMPLETED', Order::find($id)->status);
    }

    public function test_customer_cannot_open_staff_screens(): void
    {
        $this->fake();
        $this->withToken('customer-token')->getJson('/api/orders/manage')->assertForbidden();
        $this->withToken('kitchen-token')->getJson('/api/orders/manage/stats')->assertForbidden();
    }

    public function test_manager_stats(): void
    {
        $this->fake();
        $paid = $this->placeOrder()->json('data.order.id');
        $this->paymentResult($paid, 'PAID');
        $unpaid = $this->placeOrder()->json('data.order.id');
        $this->withToken('customer-token')->postJson("/api/orders/{$unpaid}/cancel");

        $this->withToken('manager-token')->getJson('/api/orders/manage/stats')
            ->assertOk()
            ->assertJsonPath('data.revenue', 230000)
            ->assertJsonPath('data.paid_orders', 1)
            ->assertJsonPath('data.cancelled', 1)
            ->assertJsonPath('data.by_status.CONFIRMED', 1)
            ->assertJsonPath('data.top_dishes.0.name', 'Ebi Sushi')
            ->assertJsonPath('data.top_dishes.0.quantity', 2)
            ->assertJsonPath('data.needs_attention.waiting_kitchen', 1);
    }
}
