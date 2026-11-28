<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $keepId = DB::table('store_settings')->orderBy('id')->value('id');
        if ($keepId !== null) {
            DB::table('store_settings')->where('id', '!=', $keepId)->delete();
        }

        Schema::table('store_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('singleton_key')->default(1)->after('id');
            $table->unique('singleton_key', 'store_settings_singleton_key_unique');
        });

        DB::statement('ALTER TABLE store_settings ADD CONSTRAINT store_settings_singleton_key_check CHECK (singleton_key = 1)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE store_settings DROP CHECK store_settings_singleton_key_check');

        Schema::table('store_settings', function (Blueprint $table) {
            $table->dropUnique('store_settings_singleton_key_unique');
            $table->dropColumn('singleton_key');
        });
    }
};
