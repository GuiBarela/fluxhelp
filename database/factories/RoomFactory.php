<?php

namespace Database\Factories;

use App\Models\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Sala '.fake()->unique()->word(),
            'kind' => 'reuniao',
            'capacity' => fake()->numberBetween(4, 30),
            'active' => true,
        ];
    }
}
