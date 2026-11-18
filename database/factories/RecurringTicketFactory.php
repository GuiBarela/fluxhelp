<?php

namespace Database\Factories;

use App\Models\RecurringTicket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RecurringTicket>
 */
class RecurringTicketFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => 'Conferir backup '.fake()->unique()->numerify('###'),
            'description' => fake()->sentence(),
            'priority' => 'media',
            'requester_id' => User::factory(),
            'frequency' => 'diaria',
            'time' => '08:00',
            'business_days_only' => true,
            'active' => true,
        ];
    }

    /** Toda semana no dia informado (0 = domingo). */
    public function weekly(int $weekday): static
    {
        return $this->state(['frequency' => 'semanal', 'weekday' => $weekday]);
    }

    public function monthly(int $day): static
    {
        return $this->state(['frequency' => 'mensal', 'day_of_month' => $day]);
    }
}
