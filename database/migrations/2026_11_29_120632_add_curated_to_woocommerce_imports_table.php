<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('woocommerce_imports', function (Blueprint $table) {
            $table->boolean('curated')->default(false);
            $table->json('source_measurements')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('woocommerce_imports', function (Blueprint $table) {
            $table->dropColumn(['curated', 'source_measurements']);
        });
    }
};
