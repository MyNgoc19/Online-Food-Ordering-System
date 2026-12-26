<?php

namespace App\Repositories\Contracts;

use App\Models\Image;
use Illuminate\Http\UploadedFile;

// HỢP ĐỒNG cho kho ảnh – hiện lưu base64 trong PostgreSQL (Eloquent\ImageRepository)
interface ImageRepositoryInterface
{
    // ĐỌC
    public function find(string $path): ?Image;

    // GHI – trả về đường dẫn để lưu vào cột image, vd "dishes/<uuid>.webp"
    public function store(UploadedFile $file, string $folder): string;

    public function delete(?string $path): void;
}
