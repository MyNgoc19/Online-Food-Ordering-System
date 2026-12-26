<?php

namespace App\Repositories\Eloquent;

use App\Models\Image;
use App\Repositories\Contracts\ImageRepositoryInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

// REPOSITORY (DB) – lưu ảnh dạng BASE64 trong bảng images
class ImageRepository implements ImageRepositoryInterface
{
    public function find(string $path): ?Image
    {
        $id = Image::idFromPath($path);

        // Ảnh kiểu cũ (lưu file trong storage, tên không phải UUID) → không có trong bảng images
        return Str::isUuid($id) ? Image::find($id) : null;
    }

    // Đọc file upload → mã hóa base64 → lưu 1 dòng
    public function store(UploadedFile $file, string $folder): string
    {
        $image = Image::create([
            'folder' => $folder,
            'mime_type' => $file->getMimeType(), // đọc từ NỘI DUNG file, không tin đuôi file
            'size' => $file->getSize(),
            'data' => base64_encode($file->getContent()),
        ]);

        return $image->path();
    }

    // Ảnh tĩnh của FE ("/images/...") và ảnh kiểu cũ (tên không phải UUID) thì bỏ qua
    public function delete(?string $path): void
    {
        $id = Image::isUploaded($path) ? Image::idFromPath($path) : null;

        if ($id && Str::isUuid($id)) {
            Image::whereKey($id)->delete();
        }
    }
}