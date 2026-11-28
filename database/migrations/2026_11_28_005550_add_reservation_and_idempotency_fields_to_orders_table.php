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
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('idempotency_scope_key', 190)->nullable()->after('user_id');
            $table->string('idempotency_key', 120)->nullable()->unique()->after('idempotency_scope_key');
            $table->string('idempotency_payload_hash', 64)->nullable()->after('idempotency_key');

            $table->timestamp('stock_reserved_at')->nullable()->after('tracking_code');
            $table->timestamp('reserved_until')->nullable()->after('stock_reserved_at');
            $table->timestamp('stock_restored_at')->nullable()->after('reserved_until');

            $table->timestamp('cancelled_at')->nullable()->after('paid_at');
            $table->string('cancellation_reason', 255)->nullable()->after('cancelled_at');

            $table->index(['status', 'reserved_until'], 'orders_status_reserved_until_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_status_reserved_until_index');
            $table->dropUnique(['idempotency_key']);
            $table->dropColumn([
                'idempotency_scope_key',
                'idempotency_key',
                'idempotency_payload_hash',
                'stock_reserved_at',
                'reserved_until',
                'stock_restored_at',
                'cancelled_at',
                'cancellation_reason',
            ]);
        });
    }
};
