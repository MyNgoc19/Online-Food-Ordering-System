<?php

namespace App\Services\Dish;

use App\Models\Dish;
use App\Models\StockReservation;
use App\Repositories\Contracts\DishRepositoryInterface;
use App\Repositories\Contracts\ImageRepositoryInterface;
use App\Repositories\Contracts\RestaurantRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * SERVICE món ăn – PHÍA GHI (CQRS Command): thêm / sửa / xóa, giá, trạng thái, số suất, ảnh, giữ / trả suất.
 * Ghi qua interface → CacheRepository ghi DB rồi tự xóa cache Redis. Ảnh: ImageRepository (base64).
 * Vi phạm quy tắc nghiệp vụ → throw \DomainException → ExceptionHandler trả 409.
 */
class DishCommandService
{
    public function __construct(
        private DishRepositoryInterface $dishes,
        private RestaurantRepositoryInterface $restaurants,
        private ImageRepositoryInterface $images,
    ) {}

    public function create(array $data): Dish
    {
        return $this->dishes->create($data);
    }

    /**
     * Transaction: lưu món + ghi lịch sử giá (model Dish tự ghi) + xóa ảnh cũ cùng thành công hoặc cùng hủy.
     * Quy tắc: đổi ảnh (hoặc bỏ ảnh riêng: image = null) → xóa ảnh upload cũ trong bảng images.
     */
    public function update(Dish $dish, array $data): Dish
    {
        return DB::transaction(function () use ($dish, $data) {
            $oldImage = $dish->image;
            $dish = $this->dishes->update($dish, $data);

            if (array_key_exists('image', $data) && $oldImage !== $dish->image) {
                $this->images->delete($oldImage);
            }

            return $dish;
        });
    }

    public function delete(Dish $dish): void
    {
        DB::transaction(function () use ($dish) {
            $this->dishes->delete($dish);          // lịch sử giá tự xóa theo (FK cascade)
            $this->images->delete($dish->image);   // ảnh upload của món
        });
    }

    public function updatePrice(Dish $dish, int $price): Dish
    {
        return $this->update($dish, ['price' => $price]);
    }

    // Quy tắc: món đã hết suất thì phải nhập số suất trước, không mở bán thẳng được
    public function updateStatus(Dish $dish, string $status): Dish
    {
        if ($status === 'available' && $dish->stock === 0) {
            throw new \DomainException('Món đã hết suất. Hãy cập nhật số suất trước khi mở bán lại.');
        }

        return $this->dishes->update($dish, ['status' => $status]);
    }

    // Số suất về 0 → tự "Hết hàng"; có suất lại → tự "Còn hàng" (model Dish lo)
    public function updateStock(Dish $dish, int $stock): Dish
    {
        return $this->dishes->update($dish, ['stock' => $stock]);
    }

    // Mã hóa ảnh thành base64 lưu vào bảng images, món giữ đường dẫn; ảnh cũ bị xóa (xem update)
    public function uploadImage(Dish $dish, UploadedFile $file): Dish
    {
        return $this->update($dish, ['image' => $this->images->store($file, 'dishes')]);
    }

    /**
     * GIỮ SUẤT cho 1 đơn (bước 1 của Saga đặt hàng – order-service điều phối).
     * Gọi lại nhiều lần với cùng order_id vẫn an toàn (idempotent):
     *   - Đơn đã giữ suất  → trả lại kết quả cũ, KHÔNG trừ thêm
     *   - Đơn đã trả suất  → từ chối (request giữ suất đến TRỄ sau khi order-service đã bù trừ)
     * Khóa bi quan từng món (DishRepository::reserveStock) chống 2 khách tranh suất cuối.
     */
    public function reserve(string $orderId, array $items): Collection
    {
        if ($this->restaurants->current()->status !== 'open') {
            throw new \DomainException('Nhà hàng đang tạm đóng cửa.');
        }

        $merged = $this->mergeItems($items);
        ksort($merged); // khóa theo id tăng dần → tránh deadlock

        DB::transaction(function () use ($orderId, $merged) {
            $reservation = $this->dishes->lockReservation($orderId);
            if ($reservation?->status === StockReservation::RESERVED) {
                return; // đã giữ trước đó
            }
            if ($reservation?->status === StockReservation::RELEASED) {
                throw new \DomainException('Đơn này đã bị hủy và trả suất, không giữ suất lại được.');
            }

            $failed = array_keys(array_filter(
                $merged,
                fn ($qty, $id) => ! $this->dishes->reserveStock($id, $qty),
                ARRAY_FILTER_USE_BOTH
            ));

            if ($failed) {
                throw new \DomainException('Không đặt được: '.$this->describeProblems($failed));
            }

            $this->dishes->saveReservation($orderId, $this->toRows($merged), StockReservation::RESERVED);
        });

        return $this->dishes->findMany(array_keys($merged))->values();
    }

    /**
     * TRẢ SUẤT của 1 đơn (hành động BÙ TRỪ của bước giữ suất). Trả đúng số đã giữ trong phiếu.
     *   - Đã trả rồi        → bỏ qua (gọi lại an toàn)
     *   - Chưa từng giữ     → ghi phiếu RELEASED rỗng: nếu request giữ suất đến trễ sẽ bị từ chối
     */
    public function release(string $orderId): void
    {
        DB::transaction(function () use ($orderId) {
            $reservation = $this->dishes->lockReservation($orderId);
            if ($reservation?->status === StockReservation::RELEASED) {
                return;
            }

            foreach ($reservation?->items ?? [] as $row) {
                $this->dishes->releaseStock($row['id'], $row['qty']);
            }

            $this->dishes->saveReservation($orderId, $reservation?->items ?? [], StockReservation::RELEASED);
        });
    }

    // Tra cứu món cho order-service (giỏ hàng, mã giảm giá): tên, giá, còn bán không
    public function lookup(array $ids): array
    {
        return $this->dishes->findMany($ids)->map(fn (Dish $d) => [
            'id' => $d->id,
            'name' => $d->name,
            'price' => $d->price,
            'stock' => $d->stock,
            'is_available' => $d->status === 'available' && ! $d->category?->hidden && $d->stock > 0,
        ])->values()->all();
    }

    private function toRows(array $merged): array
    {
        return array_map(fn ($id, $qty) => ['id' => $id, 'qty' => $qty], array_keys($merged), $merged);
    }

    // Gộp các dòng trùng món: [{id:1,qty:1},{id:1,qty:2}] → [1 => 3]
    private function mergeItems(array $items): array
    {
        $merged = [];
        foreach ($items as $item) {
            $merged[$item['id']] = ($merged[$item['id']] ?? 0) + $item['qty'];
        }

        return $merged;
    }

    // Giữ suất thất bại → đọc lại tình trạng hiện tại, ghi rõ TÊN MÓN và lý do
    // vd: "Ebi Sushi (không đủ suất); Matcha Latte (đã ngừng bán)"
    private function describeProblems(array $ids): string
    {
        $dishes = $this->dishes->findMany($ids);

        return collect($ids)->map(function ($id) use ($dishes) {
            $dish = $dishes->get($id);

            return match (true) {
                ! $dish => "Món #{$id} (không còn phục vụ)",
                $dish->status === 'hidden' || $dish->category?->hidden => "{$dish->name} (đã ngừng bán)",
                $dish->status === 'sold_out' || $dish->stock === 0 => "{$dish->name} (đã hết hàng)",
                default => "{$dish->name} (không đủ suất)",
            };
        })->implode('; ');
    }
}
