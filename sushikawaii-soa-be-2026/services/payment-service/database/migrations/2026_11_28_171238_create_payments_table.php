<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();

            // Order information from Order Service
            $table->string('order_id', 100);
            $table->string('order_code', 100);

            // Payment identification
            $table->uuid('payment_reference')->unique();
            $table->string('idempotency_key', 100)->unique();

            // Payment information
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3)->default('VND');
            $table->string('payment_method', 30)->default('VNPAY');

            // Payment status
            $table->string('status', 20)->default('PENDING');

            // Gateway information
            $table->string('gateway_transaction_no', 100)
                ->nullable()
                ->unique();

            $table->string('gateway_response_code', 20)
                ->nullable();

            $table->text('payment_url')->nullable();

            // Additional information
            $table->jsonb('metadata')->nullable();

            $table->timestamp('paid_at')->nullable();
            $table->timestamp('expired_at')->nullable();

            $table->timestamps();

            // Indexes
            $table->index('order_id');
            $table->index('order_code');
            $table->index('status');
            $table->index(['order_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
