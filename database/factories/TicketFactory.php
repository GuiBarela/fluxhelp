<?php

namespace Database\Factories;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(5),
            'description' => fake()->paragraphs(2, true),
            'status' => TicketStatus::Aberto,
            'priority' => fake()->randomElement(TicketPriority::cases()),
            'category_id' => Category::factory(),
            'requester_id' => User::factory(),
            'assignee_id' => null,
        ];
    }

    public function status(TicketStatus $status): static
    {
        return $this->state(fn () => [
            'status' => $status,
            'resolved_at' => in_array($status, [TicketStatus::Resolvido, TicketStatus::Fechado]) ? now() : null,
            'closed_at' => $status === TicketStatus::Fechado ? now() : null,
        ]);
    }
}
