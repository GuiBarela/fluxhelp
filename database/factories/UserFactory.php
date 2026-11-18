<?php

namespace Database\Factories;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Sector;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role' => Role::Admin]);
    }

    /** Pessoa do setor de TI (mesmo acesso do antigo perfil "Técnico"). */
    public function tecnico(): static
    {
        return $this->state(fn () => ['sector_id' => Sector::factory()->it()]);
    }

    /** Pessoa do setor de RH (edita o diretório de funcionários). */
    public function rh(): static
    {
        return $this->state(fn () => ['sector_id' => Sector::factory()->hr()]);
    }

    /**
     * Pessoa num setor com exatamente estas rotinas.
     *
     * @param  list<Permission>  $permissions
     */
    public function withPermissions(array $permissions): static
    {
        return $this->state(fn () => ['sector_id' => Sector::factory()->withPermissions($permissions)]);
    }

    /** Verificação em duas etapas já configurada (exigida pelo cofre). */
    public function withTwoFactor(?string $secret = null): static
    {
        return $this->state(fn () => [
            'two_factor_secret' => $secret ?? Totp::generateSecret(),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['active' => false]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
