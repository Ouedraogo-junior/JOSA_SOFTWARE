<?php

namespace App\Modules\Core\Database\Factories;

use App\Modules\Core\Models\Structure;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Structure> */
class StructureFactory extends Factory
{
    protected $model = Structure::class;

    public function definition(): array
    {
        $name = fake()->company();

        return [
            'name' => $name,
            'acronym' => strtoupper(substr(preg_replace('/\W/', '', $name), 0, 6)),
            'legal_form' => 'SARL',
            'city' => 'Ouagadougou',
            'brand_color' => '#0B2D63',
            'accent_color' => '#F07F0A',
            'active' => true,
        ];
    }
}
