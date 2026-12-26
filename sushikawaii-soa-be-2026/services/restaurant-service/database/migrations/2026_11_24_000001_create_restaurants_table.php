<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Bảng nhà hàng (chi nhánh) – Quản lý nhà hàng
return new class extends Migration
{
    public function up(): void
    {
        // Postgres: bật unaccent để tìm kiếm không dấu ("ca hoi" → "Cá Hồi")
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS unaccent');
        }

        Schema::create('restaurants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address');
            $table->string('phone', 20)->nullable();
            $table->string('opening_hours')->nullable(); // vd: 10:00 - 22:00
            $table->text('description')->nullable();
            $table->string('status', 20)->default('open'); // open | closed
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurants');
    }
};
