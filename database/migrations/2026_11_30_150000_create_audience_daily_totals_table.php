<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audience_daily_totals', function (Blueprint $table): void {
            $table->date('day');
            $table->string('metric', 12);
            $table->string('dimension', 48);
            $table->unsignedBigInteger('total');
            $table->primary(['day', 'metric', 'dimension']);
            $table->index(['metric', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audience_daily_totals');
    }
};
