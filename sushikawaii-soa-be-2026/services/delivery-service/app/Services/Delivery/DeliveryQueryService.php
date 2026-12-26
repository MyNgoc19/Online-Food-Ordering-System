<?php

namespace App\Services\Delivery;

use App\GHN\Services\GhnService;
use App\Models\Delivery;
use App\Repositories\Contracts\AddressRepositoryInterface;
use App\Repositories\Contracts\DeliveryRepositoryInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// PHÍA ĐỌC (CQRS Query): địa chỉ, phí ship, xem vận đơn
class DeliveryQueryService
{
    public function __construct(
        private GhnService $ghn,
        private AddressRepositoryInterface $addresses,
        private DeliveryRepositoryInterface $deliveries,
    ) {}

    public function provinces(): array
    {
        return $this->addresses->provinces();
    }

    public function districts(int $provinceId): array
    {
        return $this->addresses->districts($provinceId);
    }

    public function wards(int $districtId): array
    {
        return $this->addresses->wards($districtId);
    }

    // Phí ship luôn hỏi GHN (giá thay đổi theo tuyến / thời điểm) → không cache
    public function fee(array $data): array
    {
        return [
            'fee' => $this->ghn->fee($data['to_district_id'], $data['to_ward_code'], $data['portions'], $data['cod_amount'] ?? 0),
        ];
    }

    public function show(string $orderId): Delivery
    {
        return $this->deliveries->findByOrderId($orderId)
            ?? throw new NotFoundHttpException('Đơn này chưa có vận đơn giao hàng.');
    }

    public function list(array $filters): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return $this->deliveries->paginate($filters);
    }
}
