<?php

namespace Database\Factories;

use App\Models\CompanyDeadline;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompanyDeadline>
 */
class CompanyDeadlineFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Alvará de funcionamento '.fake()->unique()->numberBetween(1, 9999),
            'kind' => 'alvara',
            'issuer' => 'Prefeitura',
            'expires_at' => today()->addDays(120),
            'notice_days' => 60,
            'renew_months' => 12,
            'cost' => null,
            'cost_period' => 'anual',
            'active' => true,
        ];
    }

    public function expiresIn(int $days): static
    {
        return $this->state(fn () => ['expires_at' => today()->addDays($days)]);
    }
}
