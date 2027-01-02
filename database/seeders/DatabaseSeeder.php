<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database. Runs on every preview deploy, so it must stay safe to repeat.
     */
    public function run(): void
    {
        $this->call(PreviewSeeder::class);
    }
}
