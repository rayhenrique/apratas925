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
            $table->string('guest_token_hash', 64)->nullable()->unique()->after('idempotency_payload_hash');
            $table->timestamp('guest_token_expires_at')->nullable()->after('guest_token_hash');
            $table->timestamp('guest_token_revoked_at')->nullable()->after('guest_token_expires_at');

            $table->index(['idempotency_scope_key', 'status'], 'orders_scope_status_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_scope_status_index');
            $table->dropUnique(['guest_token_hash']);
            $table->dropColumn([
                'guest_token_hash',
                'guest_token_expires_at',
                'guest_token_revoked_at',
            ]);
        });
    }
};
