<?php

namespace Database\Factories;

use App\Models\License;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<License>
 */
class LicenseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Licença '.fake()->unique()->numerify('####'),
            'vendor' => fake()->company(),
            'kind' => 'assinatura',
            'seats' => 5,
            'cost' => 100,
            'billing' => 'mensal',
            'expires_at' => now()->addYear(),
        ];
    }
}
