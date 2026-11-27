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
        Schema::table('users', function (Blueprint $table) {
            $table->string('name', 120)->change();
            $table->string('email', 150)->change();
            $table->string('phone', 20)->nullable()->index()->after('email');
            $table->enum('role', ['customer', 'admin'])->default('customer')->index()->after('password');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['phone']);
            $table->dropIndex(['role']);
            $table->dropColumn(['phone', 'role']);
            $table->string('name', 255)->change();
            $table->string('email', 255)->change();
        });
    }
};
