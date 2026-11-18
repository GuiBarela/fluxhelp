<?php

namespace Database\Factories;

use App\Models\ServiceItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceItem>
 */
class ServiceItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Serviço '.fake()->unique()->numerify('####'),
            'description' => fake()->sentence(),
            'priority' => 'media',
            'fields' => [
                ['label' => 'Detalhes', 'type' => 'textarea', 'required' => true, 'options' => []],
            ],
            'requires_approval' => false,
            'active' => true,
        ];
    }

    /** Exige aprovação do gestor do setor de quem pede. */
    public function withApproval(): static
    {
        return $this->state(['requires_approval' => true, 'approver_mode' => 'gestor']);
    }
}
