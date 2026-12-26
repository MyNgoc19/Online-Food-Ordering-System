<?php

namespace App\Services\Image;

use App\Models\Image;
use App\Repositories\Contracts\ImageRepositoryInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// SERVICE ảnh – PHÍA ĐỌC (CQRS Query): tìm ảnh upload để trả về trình duyệt
class ImageQueryService
{
    public function __construct(private ImageRepositoryInterface $images) {}

    public function find(string $path): Image
    {
        return $this->images->find($path) ?? throw new NotFoundHttpException('Không tìm thấy ảnh.');
    }
}
