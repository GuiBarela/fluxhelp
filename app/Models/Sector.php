<?php

namespace App\Models;

use App\Enums\Permission;
use App\Models\Concerns\Auditable;
use Database\Factories\SectorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Setor da empresa. Agrupa pessoas e define o que elas podem acessar.
 */
#[Fillable(['name', 'description', 'manager_id', 'purchase_approver_id'])]
class Sector extends Model
{
    use Auditable;

    public function auditName(): string
    {
        return 'Setor';
    }

    public function auditLabel(): string
    {
        return (string) ($this->name);
    }

    /** @use HasFactory<SectorFactory> */
    use HasFactory;

    /** Gestor: aprova as solicitações do catálogo feitas pelas pessoas do setor. */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    /** Diretor: aprova as solicitações de compra feitas para o setor. */
    public function purchaseApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'purchase_approver_id');
    }

    /** Tipos de pedido que o setor atende (Pedidos aos setores). */
    public function requestTypes(): HasMany
    {
        return $this->hasMany(RequestType::class);
    }

    /** Itens do estoque do setor (limpeza, cozinha...). */
    public function supplyItems(): HasMany
    {
        return $this->hasMany(SupplyItem::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(SectorPermission::class);
    }

    /** @return list<Permission> */
    public function permissionList(): array
    {
        return $this->permissions
            ->map(fn (SectorPermission $p) => Permission::tryFrom($p->permission))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Troca as permissões do setor pela lista informada.
     *
     * @param  list<Permission>  $permissions
     */
    public function syncPermissions(array $permissions): void
    {
        $keys = array_values(array_unique(array_map(fn (Permission $p) => $p->value, $permissions)));

        $this->permissions()->whereNotIn('permission', $keys)->delete();

        $current = $this->permissions()->pluck('permission')->all();
        foreach (array_diff($keys, $current) as $key) {
            $this->permissions()->create(['permission' => $key]);
        }

        $this->unsetRelation('permissions');
    }
}
