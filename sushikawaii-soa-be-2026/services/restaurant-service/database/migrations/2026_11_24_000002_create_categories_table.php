<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Bảng danh mục món ăn – Quản lý danh mục
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();          // Sushi, Sashimi...
            $table->string('slug')->unique();          // sushi, sashimi... (dùng trên URL: /menu?category=sushi)
            $table->string('image')->nullable();       // ảnh tĩnh của FE (/images/categories/list_sushi.png) hoặc ảnh upload (categories/abc.png)
            $table->unsignedInteger('sort_order')->default(0); // thứ tự hiển thị
            $table->boolean('hidden')->default(false);  // true = ẩn với khách (ẩn luôn mọi món trong danh mục)
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};