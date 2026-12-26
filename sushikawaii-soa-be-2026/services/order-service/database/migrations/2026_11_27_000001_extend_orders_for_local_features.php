<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->string('coupon_code', 50)->nullable();
            $table->string('inventory_status', 30)->default('PENDING');
            $table->string('cancel_reason', 500)->nullable();
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->string('item_name_snapshot')->nullable();
            $table->decimal('unit_price', 12, 2)->change();
            $table->decimal('line_total', 12, 2)->change();
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->string('recipient_phone', 20)->change();
        });
        Schema::create('order_cart_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('customer_id')->index();
            $table->uuid('menu_item_id')->index();
            $table->string('name');
            $table->decimal('unit_price', 12, 2);
            $table->unsignedInteger('quantity');
            $table->timestamps();
            $table->unique(['customer_id', 'menu_item_id']);
        });
        Schema::create('order_addresses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('customer_id')->index();
            $table->string('label', 100)->nullable();
            $table->string('recipient_name', 150);
            $table->string('recipient_phone', 20);
            $table->text('address');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
        Schema::create('coupons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 50)->unique();
            $table->string('discount_type', 10);
            $table->decimal('discount_value', 12, 2);
            $table->decimal('minimum_order', 12, 2)->default(0);
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_valid')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('order_addresses');
        Schema::dropIfExists('order_cart_items');
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('item_name_snapshot');
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['discount_amount', 'coupon_code', 'inventory_status', 'cancel_reason']);
        });
    }
};
