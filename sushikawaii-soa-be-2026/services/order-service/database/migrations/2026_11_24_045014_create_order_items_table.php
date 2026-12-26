<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('order_id');
            $table->uuid('menu_item_id');

            $table->string('item_name');

            $table->decimal('unit_price');
            $table->unsignedInteger('quantity');
            $table->decimal('line_total');

            $table->timestamps();

            $table->foreign('order_id')
                ->references('id')
                ->on('orders');
//                ->cascadeOnDelete();

            $table->index('menu_item_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
