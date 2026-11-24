<?php

namespace App\Models;

use App\Enums\Permission;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Role;
use App\Models\Concerns\Auditable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'sector_id', 'active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    use Auditable;

    public function auditName(): string
    {
        return 'Usuário';
    }

    public function auditLabel(): string
    {
        return (string) ($this->name.' ('.$this->email.')');
    }

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = [
        'role' => 'usuario',
        'active' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'active' => 'boolean',
        ];
    }

    /** Administrador ou superadministrador (acesso amplo, gerencia usuários e setores). */
    public function isAdmin(): bool
    {
        return $this->role?->isAdminLevel() ?? false;
    }

    /** Superadministrador (TI): acesso total, inclusive celulares, auditoria e configurações de atendimento. */
    public function isSuperAdmin(): bool
    {
        return $this->role === Role::SuperAdmin;
    }

    /** Administradores e superadministradores ativos. */
    public function scopeAdmins(Builder $query): Builder
    {
        return $query->where('active', true)->whereIn('role', Role::adminValues());
    }

    /** Equipe de suporte: administrador ou setor com "Atender chamados". */
    public function isStaff(): bool
    {
        return $this->hasPermission(Permission::TicketsAttend);
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    /** Nome do setor (antes era um texto livre no cadastro). */
    protected function department(): Attribute
    {
        return Attribute::get(fn () => $this->sector?->name);
    }

    /**
     * Rotinas liberadas: todas para o administrador; as do setor para os demais;
     * as de uso geral para quem ainda não tem setor.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        $granted = match (true) {
            $this->isSuperAdmin() => Permission::cases(),
            $this->isAdmin() => array_values(array_filter(Permission::cases(), fn (Permission $p) => ! $p->isSuperAdminOnly())),
            $this->sector !== null => $this->sector->permissionList(),
            default => Permission::defaults(),
        };

        foreach ($granted as $permission) {
            array_push($granted, ...$permission->implies());
        }

        return array_values(array_unique($granted, SORT_REGULAR));
    }

    public function hasPermission(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * Pessoas ativas com alguma das rotinas (administradores sempre entram).
     *
     * @param  list<Permission>  $permissions
     */
    public function scopeWithAnyPermission(Builder $query, array $permissions): Builder
    {
        $keys = array_map(fn (Permission $p) => $p->value, $permissions);
        // Administrador entra se alguma das rotinas não for exclusiva do superadministrador.
        $adminCounts = collect($permissions)->contains(fn (Permission $p) => ! $p->isSuperAdminOnly());

        return $query->where('active', true)->where(fn (Builder $q) => $q
            ->whereIn('role', $adminCounts ? Role::adminValues() : [Role::SuperAdmin->value])
            ->orWhereHas('sector.permissions', fn (Builder $p) => $p->whereIn('permission', $keys)));
    }

    /** Ficha do diretório de funcionários vinculada a esta conta (se houver). */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function requestedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'requester_id');
    }

    public function assignedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assignee_id');
    }

    /** Equipe de suporte ativa (quem pode ser responsável por chamados e recebe os avisos). */
    public function scopeStaff(Builder $query): Builder
    {
        return $query->withAnyPermission([Permission::TicketsAttend]);
    }
}
