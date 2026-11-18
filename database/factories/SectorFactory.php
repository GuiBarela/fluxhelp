<?php

namespace Database\Factories;

use App\Enums\Permission;
use App\Models\Sector;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sector>
 */
class SectorFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Setor '.fake()->unique()->numerify('#####'),
        ];
    }

    /**
     * Libera as rotinas informadas (padrão: as de uso geral).
     *
     * @param  list<Permission>|null  $permissions
     */
    public function withPermissions(?array $permissions = null): static
    {
        return $this->afterCreating(fn (Sector $sector) => $sector->syncPermissions($permissions ?? Permission::defaults()));
    }

    /** Setor de TI: o mesmo acesso do antigo perfil "Técnico". */
    public function it(): static
    {
        return $this->state(['name' => 'TI '.fake()->unique()->numerify('#####')])
            ->withPermissions(Permission::itTeam());
    }

    /** Setor de RH: uso geral + editar o diretório de funcionários. */
    public function hr(): static
    {
        return $this->state(['name' => 'RH '.fake()->unique()->numerify('#####')])
            ->withPermissions([...Permission::defaults(), Permission::EmployeesManage]);
    }
}
