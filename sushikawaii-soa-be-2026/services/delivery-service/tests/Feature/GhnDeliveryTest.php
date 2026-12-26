<?php

namespace Tests\Feature;

use App\Models\Delivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Test KHÔNG gọi GHN thật: Http::fake() chặn mọi request ra ngoài và trả dữ liệu giả.
 * Http::assertSent() kiểm tra service đã gửi gì sang GHN.
 */
class GhnDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private const GHN = 'https://dev-online-gateway.ghn.vn/shiip/public-api/';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.ghn.token' => 'test-token',
            'services.ghn.shop_id' => 123,
            'services.ghn.from_district_id' => 1442,
            'services.ghn.from_ward_code' => '20109',
            'services.ghn.webhook_token' => null,
            'services.order.url' => 'http://order',
            'services.internal.token' => 'secret',
        ]);
    }

    private function ok(array $data): array
    {
        return ['code' => 200, 'message' => 'Success', 'data' => $data];
    }

    private function orderPayload(array $override = []): array
    {
        return [
            'order_id' => 'ORD-1',
            'to_name' => 'Nguyễn Văn A',
            'to_phone' => '0901234567',
            'to_address' => '12 Lê Lợi',
            'to_ward_code' => '20308',
            'to_ward_name' => 'Phường Bến Nghé',
            'to_district_id' => 1444,
            'to_district_name' => 'Quận 1',
            'to_province_name' => 'Hồ Chí Minh',
            'cod_amount' => 0,
            'items' => [
                ['name' => 'Ebi Sushi', 'quantity' => 2, 'price' => 60000],
                ['name' => 'Salmon Roll', 'quantity' => 1, 'price' => 90000],
            ],
            ...$override,
        ];
    }

    private function createDelivery(): void
    {
        Http::fake([self::GHN.'v2/shipping-order/create' => Http::response($this->ok([
            'order_code' => 'GHN123', 'total_fee' => 25000, 'expected_delivery_time' => '2026-12-04T10:00:00Z',
        ]))]);
        $this->postJson('/internal/deliveries', $this->orderPayload())->assertCreated();
    }

    // ===== Tỉnh / quận / phường =====

    public function test_provinces_are_mapped_and_cached(): void
    {
        Http::fake([self::GHN.'master-data/province' => Http::response($this->ok([
            ['ProvinceID' => 202, 'ProvinceName' => 'Hồ Chí Minh'],
        ]))]);

        $this->getJson('/api/deliveries/provinces')
            ->assertOk()
            ->assertJsonPath('data.0', ['id' => 202, 'name' => 'Hồ Chí Minh']);
        $this->getJson('/api/deliveries/provinces')->assertOk();

        // Gọi 2 lần nhưng GHN chỉ bị gọi 1 lần (lần 2 lấy từ cache)
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->hasHeader('Token', 'test-token') && $r->hasHeader('ShopId', '123'));
    }

    public function test_wards_require_district_id(): void
    {
        $this->getJson('/api/deliveries/wards')->assertStatus(422)->assertJsonValidationErrors('district_id');
    }

    public function test_wards_by_district(): void
    {
        Http::fake([self::GHN.'master-data/ward*' => Http::response($this->ok([
            ['WardCode' => '20308', 'WardName' => 'Phường Bến Nghé'],
        ]))]);

        $this->getJson('/api/deliveries/wards?district_id=1444')
            ->assertOk()->assertJsonPath('data.0.code', '20308');
    }

    // ===== Phí ship =====

    public function test_fee_uses_restaurant_address_and_portion_weight(): void
    {
        Http::fake([self::GHN.'v2/shipping-order/fee' => Http::response($this->ok(['total' => 22000]))]);

        $this->postJson('/api/deliveries/fee', ['to_district_id' => 1444, 'to_ward_code' => '20308', 'portions' => 3])
            ->assertOk()
            ->assertJsonPath('data.fee', 22000);

        Http::assertSent(fn (Request $r) => $r['from_district_id'] === 1442
            && $r['weight'] === 1200 && $r['service_type_id'] === 2);
    }

    public function test_ghn_error_becomes_409_with_message(): void
    {
        Http::fake([self::GHN.'*' => Http::response(['code' => 400, 'message' => 'Không hỗ trợ tuyến này', 'data' => null], 400)]);

        $this->postJson('/api/deliveries/fee', ['to_district_id' => 1, 'to_ward_code' => 'x', 'portions' => 1])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Giao Hàng Nhanh báo lỗi: Không hỗ trợ tuyến này');
    }

    public function test_ghn_down_becomes_409(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));

        $this->getJson('/api/deliveries/provinces')
            ->assertStatus(409)
            ->assertJsonPath('message', 'Không kết nối được tới Giao Hàng Nhanh, vui lòng thử lại.');
    }

    // ===== Tạo vận đơn =====

    public function test_create_order_sends_items_and_saves_ghn_code(): void
    {
        $this->createDelivery();

        Http::assertSent(fn (Request $r) => $r['client_order_code'] === 'ORD-1'
            && $r['weight'] === 1200          // 3 suất x 400g
            && $r['payment_type_id'] === 1
            && count($r['items']) === 2);

        $this->assertDatabaseHas('deliveries', ['order_id' => 'ORD-1', 'ghn_order_code' => 'GHN123', 'fee' => 25000, 'status' => 'ready_to_pick']);
        $this->assertDatabaseHas('delivery_logs', ['event' => 'CREATED', 'ghn_status' => 'ready_to_pick']);
    }

    public function test_ghn_error_on_create_saves_nothing(): void
    {
        Http::fake([self::GHN.'*' => Http::response(['code' => 400, 'message' => 'Sai địa chỉ'], 400)]);

        $this->postJson('/internal/deliveries', $this->orderPayload())->assertStatus(409);
        $this->assertDatabaseCount('deliveries', 0);
    }

    public function test_missing_config_gives_clear_message(): void
    {
        config(['services.ghn.token' => null]);

        $this->getJson('/api/deliveries/provinces')->assertStatus(409)
            ->assertJsonPath('message', 'Chưa cấu hình GHN_TOKEN / GHN_SHOP_ID trong .env của delivery-service.');
    }

    public function test_cannot_create_twice_for_same_order(): void
    {
        $this->createDelivery();

        $this->postJson('/internal/deliveries', $this->orderPayload())
            ->assertStatus(409)->assertJsonPath('message', 'Đơn hàng này đã có vận đơn giao hàng.');
    }

    public function test_create_validates_phone(): void
    {
        $this->postJson('/internal/deliveries', $this->orderPayload(['to_phone' => '123']))
            ->assertStatus(422)->assertJsonValidationErrors('to_phone');
    }

    // ===== Webhook =====

    private function webhook(array $override = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/deliveries/ghn/webhook', [
            'OrderCode' => 'GHN123', 'Type' => 'switch_status', 'Status' => 'picked',
            'Time' => '2099-01-01T09:00:00Z', 'ShipperName' => 'Anh Tài', 'ShipperPhone' => '0911111111',
            ...$override,
        ]);
    }

    public function test_webhook_updates_status_and_ignores_duplicates(): void
    {
        $this->createDelivery();

        $this->webhook()->assertOk()->assertJsonPath('msg', 'Đã cập nhật: Đã lấy hàng');
        $this->webhook()->assertOk()->assertJsonPath('msg', 'Đã ghi nhận trước đó'); // GHN gửi trùng

        $this->assertDatabaseHas('deliveries', ['ghn_order_code' => 'GHN123', 'status' => 'picked', 'shipper_name' => 'Anh Tài']);
        $this->assertDatabaseCount('delivery_logs', 2); // CREATED + 1 STATUS_CHANGED
    }

    public function test_webhook_ignores_status_not_in_enum(): void
    {
        $this->createDelivery();

        $this->webhook(['Status' => 'sorting'])->assertOk();                         // trạng thái trung gian
        $this->webhook(['Type' => 'update_fee', 'Status' => 'picked'])->assertOk(); // không phải đổi trạng thái

        $this->assertDatabaseHas('deliveries', ['ghn_order_code' => 'GHN123', 'status' => 'ready_to_pick']);
        $this->assertDatabaseCount('delivery_logs', 1); // chỉ có CREATED
    }

    public function test_webhook_unknown_order_still_returns_200(): void
    {
        $this->webhook(['OrderCode' => 'KHONGCO'])->assertOk()->assertJsonPath('success', false);
        $this->assertDatabaseCount('delivery_logs', 0);
    }

    public function test_webhook_ignored_after_final_status(): void
    {
        $this->createDelivery();
        $this->webhook(['Status' => 'delivered']);

        $this->webhook(['Status' => 'delivery_fail', 'Time' => '2099-01-01T10:00:00Z'])
            ->assertOk()->assertJsonPath('msg', 'Vận đơn đã kết thúc');
        $this->assertSame('delivered', Delivery::first()->status);
    }

    public function test_webhook_rejects_wrong_token(): void
    {
        config(['services.ghn.webhook_token' => 'bi-mat']);

        $this->webhook()->assertForbidden();
        $this->withHeader('X-Webhook-Token', 'bi-mat')->postJson('/api/deliveries/ghn/webhook', [
            'OrderCode' => 'KHONGCO', 'Type' => 'switch_status', 'Time' => '2026-12-03T09:00:00Z',
        ])->assertOk();
    }

    // ===== Xem / hủy =====

    public function test_staff_can_view_timeline_customer_cannot(): void
    {
        $this->createDelivery();
        $this->webhook();

        $this->withHeader('X-User-Role', 'manager')->getJson('/api/deliveries/ORD-1')
            ->assertOk()
            ->assertJsonPath('data.status_label', 'Đã lấy hàng')
            ->assertJsonPath('data.shipper.name', 'Anh Tài')
            ->assertJsonPath('data.logs.0.event', 'CREATED')
            ->assertJsonPath('data.logs.1.status', 'picked');

        $this->withHeader('X-User-Role', 'customer')->getJson('/api/deliveries/ORD-1')->assertForbidden();
        $this->withHeader('X-User-Role', 'manager')->getJson('/api/deliveries/KHONGCO')->assertNotFound();
    }

    public function test_cancel_before_pickup(): void
    {
        $this->createDelivery();
        Http::fake([self::GHN.'v2/switch-status/cancel' => Http::response($this->ok([]))]);

        $this->postJson('/internal/deliveries/ORD-1/cancel')->assertOk()->assertJsonPath('data.status', 'cancel');
        $this->assertDatabaseHas('delivery_logs', ['event' => 'CANCELLED']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'cancel') && $r['order_codes'] === ['GHN123']);
    }

    public function test_cancel_twice_is_safe_and_calls_ghn_once(): void
    {
        $this->createDelivery();
        Http::fake([self::GHN.'v2/switch-status/cancel' => Http::response($this->ok([]))]);

        $this->postJson('/internal/deliveries/ORD-1/cancel', ['reason' => 'Khách hủy đơn'])
            ->assertOk()->assertJsonPath('msg', 'Đã hủy vận đơn GHN.');
        // order-service bị timeout nên gọi lại
        $this->postJson('/internal/deliveries/ORD-1/cancel')
            ->assertOk()->assertJsonPath('msg', 'Vận đơn đã được hủy trước đó.');

        Http::assertSentCount(1); // chỉ 1 lần gọi GHN hủy, lần gọi lại KHÔNG gọi GHN
        $this->assertDatabaseHas('delivery_logs', ['event' => 'CANCELLED', 'message' => 'Khách hủy đơn']);
    }

    public function test_cancel_unknown_order_is_404(): void
    {
        $this->postJson('/internal/deliveries/KHONGCO/cancel')->assertNotFound();
    }

    public function test_ghn_refuses_cancel_keeps_status(): void
    {
        $this->createDelivery();
        Http::fake([self::GHN.'v2/switch-status/cancel' => Http::response(['code' => 400, 'message' => 'Đơn hàng đã được lấy'], 400)]);

        $this->postJson('/internal/deliveries/ORD-1/cancel')
            ->assertStatus(409)->assertJsonPath('message', 'Giao Hàng Nhanh báo lỗi: Đơn hàng đã được lấy');
        $this->assertSame('ready_to_pick', Delivery::first()->status);
        $this->assertDatabaseMissing('delivery_logs', ['event' => 'CANCELLED']);
    }

    public function test_cannot_cancel_after_pickup(): void
    {
        $this->createDelivery();
        $this->webhook(); // picked

        $this->postJson('/internal/deliveries/ORD-1/cancel')
            ->assertStatus(409)
            ->assertJsonPath('message', 'Vận đơn đang ở trạng thái "Đã lấy hàng", không hủy được nữa.');
        $this->assertSame('picked', Delivery::first()->status);
    }

    public function test_staff_list_and_order_notified_when_delivered(): void
    {
        $this->createDelivery();
        Http::fake(['order/api/internal/orders/delivery-status' => Http::response(['success' => true])]);

        $this->withHeader('X-User-Role', 'shipper')->getJson('/api/deliveries?status=ready_to_pick')
            ->assertOk()->assertJsonPath('data.0.ghn_order_code', 'GHN123');
        $this->withHeader('X-User-Role', 'customer')->getJson('/api/deliveries')->assertForbidden();

        $this->webhook(['Status' => 'delivered', 'Time' => '2099-01-01T12:00:00Z'])->assertOk();

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'orders/delivery-status')
            && $r['order_id'] === 'ORD-1' && $r['delivery_status'] === 'DELIVERED' && $r->hasHeader('Authorization', 'Bearer secret'));
    }
}
