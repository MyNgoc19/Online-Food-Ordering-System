<?php

namespace App\GHN\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * GhnService
 * createOrder(): tạo giao dịch bên đối tác
 * verifyWebhook(): kiểm tra request đối tác gọi về có thật không
 * (header Token + ShopId)
 */
class GhnService
{
    private array $config;

    public function __construct()
    {
        $this->config = config('services.ghn');
    }

    //Lấy danh sách tỉnh/thành phố
    public function provinces(): array
    {
        return array_map(
            fn ($p) => [
                'id' => $p['ProvinceID'],
                'name' => $p['ProvinceName']
            ],
            $this->call('get', 'master-data/province')
        );
    }

    //Lấy danh sách quận/huyện
    public function districts(int $provinceId): array
    {
        return array_map(
            fn ($d) => [
                'id' => $d['DistrictID'],
                'name' => $d['DistrictName']
            ],
            $this->call('get', 'master-data/district', [
                'province_id' => $provinceId
            ])
        );
    }

    //Lấy danh sách phường/xã
    public function wards(int $districtId): array
    {
        return array_map(
            fn ($w) => [
                'code' => $w['WardCode'],
                'name' => $w['WardName']
            ],
            $this->call('get', 'master-data/ward', [
                'district_id' => $districtId
            ])
        );
    }

    // Phí ship (VND) từ nhà hàng tới địa chỉ khách
    public function fee(int $toDistrictId, string $toWardCode, int $portions, int $codAmount = 0): int
    {
        return (int) $this->call('post', 'v2/shipping-order/fee', [
            ...$this->package($portions),
            'to_district_id' => $toDistrictId,
            'to_ward_code' => $toWardCode,
            'cod_value' => $codAmount,
        ])['total'];
    }

    /**
     * Tạo vận đơn (giống create_payment_url tạo giao dịch VNPAY).
     * $order: order_id, to_* , cod_amount, items[{name, quantity, price}]
     * Trả về: order_code (mã vận đơn), total_fee, expected_delivery_time
     */
    public function createOrder(array $order): array
    {
        $portions = array_sum(array_column($order['items'], 'quantity'));

        return $this->call('post', 'v2/shipping-order/create', [
            ...$this->package($portions),
            'payment_type_id' => 1,               // nhà hàng trả phí ship cho GHN
            'required_note' => 'KHONGCHOXEMHANG', // đồ ăn đóng hộp, không cho mở
            'client_order_code' => $order['order_id'],
            'to_name' => $order['to_name'],
            'to_phone' => $order['to_phone'],
            'to_address' => $order['to_address'],
            'to_ward_code' => $order['to_ward_code'],
            'to_ward_name' => $order['to_ward_name'],
            'to_district_id' => $order['to_district_id'],
            'to_district_name' => $order['to_district_name'],
            'to_province_name' => $order['to_province_name'],
            'cod_amount' => $order['cod_amount'] ?? 0,
            'content' => 'Đồ ăn SushiKawaii – đơn #'.$order['order_id'],
            'items' => array_map(fn ($i) => [
                'name' => $i['name'], 'quantity' => $i['quantity'], 'price' => $i['price'],
            ], $order['items']),
        ]);
    }

    public function cancelOrder(string $ghnOrderCode): void
    {
        $this->call('post', 'v2/switch-status/cancel', ['order_codes' => [$ghnOrderCode]]);
    }


    //kiểm tra request gọi về có đúng là GHN không => webhook
    //GHN không ký HMAC như VNPAY, nhưng cho đặt 1 header riêng → so với GHN_WEBHOOK_TOKEN.
    public function verifyWebhook(?string $token): bool
    {
        $secret = $this->config['webhook_token'] ?? null;
        return ! $secret || hash_equals($secret, (string) $token);
    }


    // thông tin kiện hàng
    //Lấy thông tin địa chỉ gửi hàng từ cấu hình
    // Tính khối lượng dựa trên số suất ăn
    // Lấy kích thước kiện hàng từ cấu hình
    private function package(int $portions): array
    {
        return [
            'service_type_id' => 2, // hàng nhẹ < 20kg
            'from_district_id' => $this->config['from_district_id'],
            'from_ward_code' => $this->config['from_ward_code'],
            'weight' => max(1, $portions) * $this->config['portion_weight'],
            ...$this->config['box'],
        ];
    }

    // Gửi request, lấy phần "data" => hàm xử lý chung khi giao tiếp với GHN API
    private function call(string $method, string $path, array $data = []): array
    {
        try {
            $response = $this->client()->{$method}($path, $data);
        } catch (ConnectionException) {
            throw new \DomainException('Không kết nối được tới Giao Hàng Nhanh, vui lòng thử lại.');
        }

        if ($response->failed() || $response->json('code') !== 200) {
            throw new \DomainException('Giao Hàng Nhanh báo lỗi: '.($response->json('message') ?? 'HTTP '.$response->status()));
        }

        return $response->json('data') ?? [];
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl($this->config['base_url'])
            ->withHeaders([
                'Token' => $this->config['token'],
                'ShopId' => $this->config['shop_id'],
            ])
            ->acceptJson()
            ->timeout(10);
    }
}
