<?php

namespace Database\Seeders;

use App\Modules\Core\Database\Seeders\CoreSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Chaque module ajoute ici son seeder de démonstration. */
    public function run(): void
    {
        $this->call([
            CoreSeeder::class,
            DemoSeeder::class,
        ]);
    }
}
