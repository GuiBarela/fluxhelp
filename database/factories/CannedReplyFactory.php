<?php

namespace Database\Factories;

use App\Models\CannedReply;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CannedReply>
 */
class CannedReplyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->unique()->sentence(3),
            'body' => 'Olá, {nome}! '.fake()->sentence(),
        ];
    }
}
