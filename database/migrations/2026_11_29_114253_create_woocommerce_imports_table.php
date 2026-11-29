<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('woocommerce_imports', function (Blueprint $table) {
            $table->unsignedBigInteger('legacy_id')->primary();
            $table->foreignId('product_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('sku', 80);
            $table->json('category_paths');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('woocommerce_imports');
    }
};
