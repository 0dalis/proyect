<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // En producción nunca se crean empresas ni cuentas demo
        $this->call(app()->isProduction()
            ? [PlatformSeeder::class]
            : [PlatformSeeder::class, DemoCompanySeeder::class, DemoHistorySeeder::class]);
    }
}
