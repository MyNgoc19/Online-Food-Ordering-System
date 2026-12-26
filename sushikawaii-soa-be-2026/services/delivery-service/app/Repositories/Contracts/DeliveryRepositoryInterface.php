<?php

namespace App\Repositories\Contracts;

use App\Models\Delivery;

// Bảng deliveries (giống IPaymentRepository)
interface DeliveryRepositoryInterface
{
    // Danh sách cho màn điều phối giao hàng: lọc theo trạng thái GHN, mã đơn / mã GHN / tên / SĐT
    public function paginate(array $filters): \Illuminate\Contracts\Pagination\LengthAwarePaginator;

    public function findByOrderId(string $orderId): ?Delivery;

    // Khóa dòng (lockForUpdate) – dùng khi xử lý webhook / hủy, tránh 2 request sửa cùng lúc
    public function findByOrderIdForUpdate(string $orderId): ?Delivery;

    public function findByGhnCodeForUpdate(string $ghnOrderCode): ?Delivery;

    public function create(array $data): Delivery;

    public function update(Delivery $delivery, array $data): Delivery;
}
