<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Permission;
use App\Enums\Role;
use App\Support\Totp;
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
#[Hidden(['password', 'remember_token', 'two_factor_secret'])]
class User extends Authenticatable
{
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
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /** Verificação em duas etapas configurada e confirmada? */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /**
     * Confere um código do aplicativo autenticador e registra o intervalo usado,
     * para que o mesmo código não sirva duas vezes.
     */
    public function verifyTwoFactorCode(string $code): bool
    {
        if ($this->two_factor_secret === null) {
            return false;
        }

        $step = Totp::verify($this->two_factor_secret, $code, $this->two_factor_last_step);
        if ($step === null) {
            return false;
        }

        $this->forceFill(['two_factor_last_step' => $step])->save();

        return true;
    }

    public function disableTwoFactor(): void
    {
        $this->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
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
            $this->isAdmin() => Permission::cases(),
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

        return $query->where('active', true)->where(fn (Builder $q) => $q
            ->where('role', Role::Admin->value)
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
