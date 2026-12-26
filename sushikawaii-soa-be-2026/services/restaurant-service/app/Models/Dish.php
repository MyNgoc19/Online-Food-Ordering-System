<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dish extends Model
{
    // available: còn hàng | sold_out: hết hàng | hidden: ẩn khỏi thực đơn
    public const STATUSES = ['available', 'sold_out', 'hidden'];

    // Giá trị mặc định khi tạo mới (khớp với migration)
    protected $attributes = ['status' => 'available', 'is_featured' => false, 'stock' => 0];

    // Hệ thống chỉ có 1 nhà hàng → món không cần restaurant_id
    protected $fillable = [
        'category_id', 'name', 'description', 'image',
        'price', 'status', 'stock', 'is_featured', 'rating',
    ];

    protected $casts = [
        'price' => 'integer',
        'stock' => 'integer',
        'is_featured' => 'boolean',
        'rating' => 'float',
    ];

    /**
     * Tự ghi lịch sử mỗi khi giá thay đổi (dù đổi qua API nào: PUT món hay PATCH giá).
     * Sự kiện "updated" chạy SAU khi lưu thành công:
     *   - wasChanged('price'): giá có thực sự đổi không
     *   - getOriginal('price'): giá cũ (trước khi lưu)
     * Người đổi lấy từ header do gateway gắn (X-User-Id, X-User-Role).
     */
    protected static function booted(): void
    {
        // SỐ SUẤT ↔ TRẠNG THÁI (chạy trước mỗi lần lưu, cho mọi API):
        //   còn hàng mà suất = 0           → tự "Hết hàng"
        //   đang hết hàng, suất từ 0 lên >0 → tự "Còn hàng"
        static::saving(function (Dish $dish) {
            if ($dish->stock === 0 && $dish->status === 'available') {
                $dish->status = 'sold_out';
            } elseif ($dish->stock > 0 && $dish->status === 'sold_out' && $dish->getOriginal('stock') === 0) {
                $dish->status = 'available';
            }
        });

        static::updated(function (Dish $dish) {
            if (! $dish->wasChanged('price')) {
                return;
            }

            $dish->priceHistories()->create([
                'old_price' => $dish->getOriginal('price'),
                'new_price' => $dish->price,
                'changed_by' => request()->header('X-User-Id'),
                'changed_by_role' => request()->header('X-User-Role'),
            ]);
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    // 1 món có nhiều lần đổi giá, mới nhất lên đầu
    public function priceHistories(): HasMany
    {
        return $this->hasMany(DishPriceHistory::class)->latest('id');
    }

    // Ảnh riêng của món, không có thì dùng ảnh danh mục
    public function imageUrl(): ?string
    {
        return $this->image ? Image::url($this->image) : $this->category?->imageUrl();
    }
}
