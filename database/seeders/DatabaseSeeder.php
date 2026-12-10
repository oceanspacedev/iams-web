<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            BusinessEntitySeeder::class,
            SampleDataSeeder::class,
            UserSeeder::class,
            CsaStoresSeeder::class,
            ChecklistTemplateSeeder::class,
        ]);
    }
}
