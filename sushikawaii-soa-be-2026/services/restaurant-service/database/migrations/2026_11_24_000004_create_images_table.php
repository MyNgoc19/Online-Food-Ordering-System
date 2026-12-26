<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ảnh upload (món, danh mục) lưu dạng BASE64 trong DB.
 * Tách bảng riêng: bảng dishes / categories chỉ giữ đường dẫn ngắn "dishes/<uuid>.webp"
 * → SELECT thực đơn và cache Redis không phải kéo theo chuỗi base64 nặng.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('images', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('folder', 30);          // dishes | categories
            $table->string('mime_type', 30);       // image/jpeg, image/png, image/webp
            $table->unsignedInteger('size');       // dung lượng gốc (byte)
            $table->longText('data');              // nội dung ảnh đã mã hóa base64
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('images');
    }
};
