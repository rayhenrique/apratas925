<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            AdminUserSeeder::class,
            StoreSettingSeeder::class,
        ]);

        if (app()->environment(['local', 'testing']) && config('store.seed_demo_catalog') === true) {
            $this->call(CatalogDemoSeeder::class);
        }
    }
}
