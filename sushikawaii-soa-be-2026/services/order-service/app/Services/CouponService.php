<?php

namespace App\Services;

use App\Enums\CouponDiscountType;
use App\Enums\CouponRedemptionStatus;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Mã giảm giá – tách ra từ OrderService để OrderService và OrderSagaOrchestrator DÙNG CHUNG.
 * Vòng đời 1 lượt dùng mã: RESERVED (lúc tạo đơn) → APPLIED (đã thanh toán) | RELEASED (đơn bị hủy).
 */
class CouponService
{
    public function findAvailable(
        string $code,
        string $subtotal,
        ?string $customerId = null,
        bool $lockForUpdate = false
    ): Coupon {
        $couponQuery = Coupon::query()
            ->whereRaw('LOWER(code) = ?', [Str::lower($code)]);

        if ($lockForUpdate) {
            $couponQuery->lockForUpdate();
        }

        $coupon = $couponQuery->first();

        if (
            ! $coupon
            || ! $coupon->is_valid
            || ($coupon->starts_at && $coupon->starts_at->isFuture())
            || ($coupon->expires_at && $coupon->expires_at->isPast())
            || bccomp($subtotal, (string) $coupon->minimum_order, 2) < 0
        ) {
            throw new ConflictHttpException(
                'Coupon is invalid or does not meet the requirements.'
            );
        }

        $reservedUses = CouponRedemption::query()
            ->where('coupon_id', $coupon->id)
            ->where('status', CouponRedemptionStatus::Reserved->value)
            ->count();

        if (
            $coupon->max_uses !== null
            && $coupon->used_count + $reservedUses >= $coupon->max_uses
        ) {
            throw new ConflictHttpException(
                'Coupon has reached its usage limit.'
            );
        }

        if ($customerId !== null && $coupon->per_customer_limit !== null) {
            $customerUses = CouponRedemption::query()
                ->where('coupon_id', $coupon->id)
                ->where('customer_id', $customerId)
                ->whereIn('status', [
                    CouponRedemptionStatus::Reserved->value,
                    CouponRedemptionStatus::Applied->value,
                ])
                ->count();

            if ($customerUses >= $coupon->per_customer_limit) {
                throw new ConflictHttpException(
                    'Coupon has reached its per-customer usage limit.'
                );
            }
        }

        return $coupon;
    }

    public function discount(Coupon $coupon, string $subtotal): string
    {
        if (CouponDiscountType::isPercentage($coupon->discount_type)) {
            $percentageDiscount = bcdiv(
                bcmul($subtotal, (string) $coupon->discount_value, 4),
                '100',
                3
            );
            $discount = bcadd($percentageDiscount, '0.005', 2);
        } elseif (CouponDiscountType::isFixedAmount($coupon->discount_type)) {
            $discount = bcadd((string) $coupon->discount_value, '0', 2);
        } else {
            throw new RuntimeException(
                'Coupon discount type is invalid.'
            );
        }

        if (
            $coupon->max_discount_amount !== null
            && bccomp(
                $discount,
                (string) $coupon->max_discount_amount,
                2
            ) > 0
        ) {
            $discount = bcadd(
                (string) $coupon->max_discount_amount,
                '0',
                2
            );
        }

        return bccomp($discount, $subtotal, 2) > 0
            ? $subtotal
            : $discount;
    }

    public function release(string $orderId): void
    {
        CouponRedemption::query()
            ->where('order_id', $orderId)
            ->where('status', CouponRedemptionStatus::Reserved->value)
            ->update([
                'status' => CouponRedemptionStatus::Released->value,
                'released_at' => now(),
            ]);
    }

    // Giữ 1 lượt dùng mã cho đơn (gọi trong transaction tạo đơn)
    public function reserve(Coupon $coupon, string $orderId, string $customerId, string $discountAmount): void
    {
        CouponRedemption::query()->create([
            'coupon_id' => $coupon->id,
            'order_id' => $orderId,
            'customer_id' => $customerId,
            'discount_amount' => $discountAmount,
            'status' => CouponRedemptionStatus::Reserved->value,
            'reserved_at' => now(),
        ]);
    }

    // Đơn đã thanh toán → chốt lượt dùng mã (gọi trong transaction, đơn đã bị khóa)
    public function apply(string $orderId): void
    {
        $redemption = CouponRedemption::query()->where('order_id', $orderId)->lockForUpdate()->first();

        if ($redemption && $redemption->status === CouponRedemptionStatus::Reserved) {
            $redemption->update(['status' => CouponRedemptionStatus::Applied, 'applied_at' => now()]);
            Coupon::query()->whereKey($redemption->coupon_id)->increment('used_count');
        }
    }
}
