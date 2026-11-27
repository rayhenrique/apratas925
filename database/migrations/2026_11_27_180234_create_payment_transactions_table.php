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
        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('gateway', 30)->default('mercado_pago');
            $table->string('external_reference', 120)->index();
            $table->string('provider_payment_id', 120)->nullable()->index();
            $table->string('payment_method', 40)->nullable();
            $table->string('status', 40)->index();
            $table->decimal('amount', 10, 2);
            $table->json('payload')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['gateway', 'provider_payment_id'],
                'payment_transactions_gateway_provider_payment_unique'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');
    }
};
