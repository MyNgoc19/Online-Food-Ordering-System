<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->decimal('refunded_amount', 12, 2)->default(0);
        });

        Schema::create('refund_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->uuid('order_id')->index();
            $table->string('refund_ref', 100)->unique();
            $table->string('idempotency_key', 100)->unique();
            $table->decimal('amount', 12, 2);
            $table->text('reason');
            $table->string('status', 30)->index();
            $table->string('provider_refund_id', 100)->nullable();
            $table->string('provider_response_code', 50)->nullable();
            $table->timestampTz('requested_at');
            $table->timestampTz('processed_at')->nullable();
            $table->jsonb('raw_response_json')->nullable();
            $table->timestampsTz();

            $table->index(['payment_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refund_requests');

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn('refunded_amount');
        });
    }
};
