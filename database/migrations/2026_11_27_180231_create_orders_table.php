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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 30)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_name', 150);
            $table->string('customer_email', 150);
            $table->string('customer_phone', 20);
            $table->string('shipping_zip', 15);
            $table->string('shipping_street', 180);
            $table->string('shipping_number', 30);
            $table->string('shipping_complement', 100)->nullable();
            $table->string('shipping_neighborhood', 100);
            $table->string('shipping_city', 100);
            $table->string('shipping_state', 2);
            $table->enum('checkout_channel', ['mercado_pago', 'whatsapp'])->index();
            $table->enum('status', [
                'pending_payment',
                'awaiting_whatsapp',
                'paid',
                'shipped',
                'delivered',
                'cancelled',
            ])->default('pending_payment')->index();
            $table->decimal('subtotal_amount', 10, 2);
            $table->decimal('shipping_amount', 10, 2)->default(0.00);
            $table->decimal('total_amount', 10, 2);
            $table->string('tracking_code', 80)->nullable();
            $table->timestamp('whatsapp_sent_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
