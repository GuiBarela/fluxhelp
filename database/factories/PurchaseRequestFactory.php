<?php

namespace Database\Factories;

use App\Models\PurchaseRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PurchaseRequest> */
class PurchaseRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->words(3, true),
            'justification' => fake()->sentence(),
            'requester_id' => User::factory(),
            'status' => 'aguardando_aprovacao',
            'status_since' => now(),
            'urgency' => 'normal',
            'estimated_total' => 100,
        ];
    }

    /** Em uma situação, parada há N dias. */
    public function at(string $status, int $daysAgo = 0): static
    {
        return $this->state(['status' => $status, 'status_since' => now()->subDays($daysAgo)]);
    }
}
