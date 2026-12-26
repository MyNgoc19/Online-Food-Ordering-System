<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        //Nhà cung cấp
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id(); //ID nhà cung cấp
            $table->string('code', 30)->unique(); //Mã nhà cung cấp
            $table->string('name'); //Tên
            $table->string('phone', 20)->nullable(); //Số điện thoại
            $table->text('address')->nullable(); //Địa chỉ
            $table->string('tax_code', 20)->nullable(); //Mã số thuế
            $table->boolean('is_active')->default(true); //Còn hợp tác hay không
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
