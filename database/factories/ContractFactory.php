<?php

namespace Database\Factories;

use App\Models\Contract;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contract>
 */
class ContractFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Contrato '.fake()->unique()->numerify('####'),
            'supplier' => fake()->company(),
            'kind' => 'internet',
            'starts_at' => now()->subYear(),
            'ends_at' => now()->addYear(),
            'monthly_value' => 500,
            'auto_renew' => false,
            'notice_days' => 30,
        ];
    }
}
