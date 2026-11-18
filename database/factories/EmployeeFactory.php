<?php

namespace Database\Factories;

use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    public const JOB_TITLES = [
        'Assistente Administrativo', 'Analista Financeiro', 'Vendedor', 'Gerente Comercial',
        'Auxiliar de Logística', 'Comprador', 'Recepcionista', 'Analista Contábil', 'Supervisor de Operações',
    ];

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'job_title' => fake()->randomElement(self::JOB_TITLES),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('(11) 9####-####'),
            'extension' => (string) fake()->unique()->numberBetween(200, 899),
            'active' => true,
        ];
    }
}
