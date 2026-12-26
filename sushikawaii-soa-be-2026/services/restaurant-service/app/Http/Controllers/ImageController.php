<?php

namespace App\Http\Controllers;

use App\Services\Image\ImageQueryService;
use Illuminate\Http\Response;

// CONTROLLER ảnh: GET /api/menu/images/{path} → giải mã base64, trả file ảnh (không bọc JSON)
class ImageController extends Controller
{
    public function __construct(private ImageQueryService $query) {}

    public function show(string $path): Response
    {
        $image = $this->query->find($path);

        return response($image->content(), 200, [
            'Content-Type' => $image->mime_type,
            'Cache-Control' => 'public, max-age=86400', // trình duyệt giữ 1 ngày, đỡ gọi lại
        ]);
    }
}
