<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'orders'] as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->string('terms_version', 24)->nullable();
                $blueprint->timestamp('terms_accepted_at')->nullable()->default(null);
                $blueprint->string('privacy_version', 24)->nullable();
                $blueprint->timestamp('privacy_acknowledged_at')->nullable()->default(null);
            });
        }
    }

    public function down(): void
    {
        foreach (['orders', 'users'] as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn(['terms_version', 'terms_accepted_at', 'privacy_version', 'privacy_acknowledged_at']);
            });
        }
    }
};
