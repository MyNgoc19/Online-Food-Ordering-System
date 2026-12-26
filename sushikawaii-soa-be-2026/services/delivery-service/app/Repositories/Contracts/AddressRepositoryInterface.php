<?php

namespace App\Repositories\Contracts;

// Địa chỉ hành chính (tỉnh / quận / phường) – nguồn dữ liệu là GHN
interface AddressRepositoryInterface
{
    public function provinces(): array;

    public function districts(int $provinceId): array;

    public function wards(int $districtId): array;
}
