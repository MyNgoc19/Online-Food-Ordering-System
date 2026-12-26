<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table): void {
            $table->text('description')->nullable();
            $table->decimal('max_discount_amount', 12, 2)->nullable();
            $table->unsignedInteger('per_customer_limit')->nullable();
            $table->timestampTz('starts_at')->nullable();
            $table->string('discount_type', 20)->change();
        });
        DB::table('coupons')
            ->where('discount_type', 'PERCENT')
            ->update(['discount_type' => 'PERCENTAGE']);
        DB::table('coupons')
            ->where('discount_type', 'FIXED')
            ->update(['discount_type' => 'FIXED_AMOUNT']);

        Schema::create('coupon_redemptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('coupon_id')->constrained('coupons')->cascadeOnDelete();
            $table->uuid('order_id')->unique();
            $table->uuid('customer_id')->index();
            $table->decimal('discount_amount', 12, 2);
            $table->string('status', 20)->index();
            $table->timestampTz('reserved_at');
            $table->timestampTz('applied_at')->nullable();
            $table->timestampTz('released_at')->nullable();
            $table->timestampsTz();
            $table->unique(['coupon_id', 'order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_redemptions');

        DB::table('coupons')
            ->where('discount_type', 'PERCENTAGE')
            ->update(['discount_type' => 'PERCENT']);
        DB::table('coupons')
            ->where('discount_type', 'FIXED_AMOUNT')
            ->update(['discount_type' => 'FIXED']);

        Schema::table('coupons', function (Blueprint $table): void {
            $table->dropColumn([
                'description',
                'max_discount_amount',
                'per_customer_limit',
                'starts_at',
            ]);
            $table->string('discount_type', 10)->change();
        });
    }
};
