<?php

namespace App\Repositories\Cache;

use App\GHN\Services\GhnService;
use App\Repositories\Contracts\AddressRepositoryInterface;

/**
 * Tỉnh / quận / phường gần như không đổi → lấy từ Redis, hết cache mới hỏi GHN.
 * (Ở đây "nguồn thật" là GhnService chứ không phải DB.)
 */
class AddressCacheRepository extends CacheRepository implements AddressRepositoryInterface
{
    public function __construct(private GhnService $ghn) {}

    public function provinces(): array
    {
        return $this->remember('provinces', [], fn () => $this->ghn->provinces());
    }

    public function districts(int $provinceId): array
    {
        return $this->remember('districts', [$provinceId], fn () => $this->ghn->districts($provinceId));
    }

    public function wards(int $districtId): array
    {
        return $this->remember('wards', [$districtId], fn () => $this->ghn->wards($districtId));
    }
}
