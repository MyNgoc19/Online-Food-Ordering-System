<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Ảnh upload lưu dạng BASE64 trong bảng images.
 * Cột image của món / danh mục có 2 loại giá trị:
 *   "/images/dishes/sushi_1.jpg"  → ảnh tĩnh có sẵn trong public của FE
 *   "dishes/<uuid>.webp"          → ảnh upload, nằm trong bảng images (id = <uuid>)
 */
class Image extends Model
{
    use HasUuids;

    protected $fillable = ['folder', 'mime_type', 'size', 'data'];

    protected $casts = ['size' => 'integer'];

    // Đường dẫn lưu vào cột image: "dishes/<uuid>.webp"
    public function path(): string
    {
        return $this->folder.'/'.$this->id.'.'.explode('/', $this->mime_type)[1];
    }

    // Giải mã base64 → bytes ảnh gốc để trả về trình duyệt
    public function content(): string
    {
        return base64_decode($this->data);
    }

    // "dishes/<uuid>.webp" → "<uuid>"
    public static function idFromPath(string $path): string
    {
        return pathinfo($path, PATHINFO_FILENAME);
    }

    public static function isUploaded(?string $image): bool
    {
        return $image && ! str_starts_with($image, '/') && ! str_starts_with($image, 'http');
    }

    // Giá trị cột image → URL cho FE (ảnh upload đi qua API /api/menu/images/...)
    public static function url(?string $image): ?string
    {
        if (! $image) {
            return null;
        }

        return self::isUploaded($image) ? '/api/menu/images/'.$image : $image;
    }
}
