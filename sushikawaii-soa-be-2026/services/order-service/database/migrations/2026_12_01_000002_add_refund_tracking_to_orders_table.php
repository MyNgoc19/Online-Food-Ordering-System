<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('refund_status_snapshot', 30)->nullable()->index();
            $table->string('refund_reference', 100)->nullable()->unique();
            $table->timestampTz('cancellation_requested_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique(['refund_reference']);
            $table->dropIndex(['refund_status_snapshot']);
            $table->dropColumn([
                'refund_status_snapshot',
                'refund_reference',
                'cancellation_requested_at',
            ]);
        });
    }
};
