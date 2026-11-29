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
        Schema::create('admin_release_acknowledgments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->string('version', 50);
            $table->timestamp('acknowledged_at');
            $table->timestamps();

            $table->unique(['user_id', 'version'], 'admin_release_ack_user_version_unique');
            $table->index(['user_id', 'acknowledged_at'], 'admin_release_ack_user_date_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_release_acknowledgments');
    }
};
