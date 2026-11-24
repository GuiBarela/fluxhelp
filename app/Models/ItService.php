<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Serviço de TI que as pessoas usam (ex.: "E-mail", "Internet", "Sistema financeiro") e do que
 * ele depende: servidores, domínios, equipamentos, contratos e outros serviços. Com isso, quando
 * algo cai ou uma mudança é planejada, o painel mostra quem é afetado.
 */
#[Fillable(['name', 'description', 'criticality', 'owner_id'])]
class ItService extends Model
{
    use Auditable;

    public function auditName(): string
    {
        return 'Serviço (mapa)';
    }

    public function auditLabel(): string
    {
        return (string) ($this->name);
    }

    public const CRITICALITIES = ['baixa' => 'Baixa', 'media' => 'Média', 'alta' => 'Alta (a empresa para)'];

    /** Tipos de componente: chave gravada no banco => [classe, rótulo]. */
    public const COMPONENT_TYPES = [
        'servidor' => [Server::class, 'Servidores'],
        'dominio' => [Domain::class, 'Domínios'],
        'ativo' => [Asset::class, 'Equipamentos'],
        'contrato' => [Contract::class, 'Contratos / fornecedores'],
        'servico' => [ItService::class, 'Outros serviços'],
    ];

    public const STATUS_LABELS = [
        'fora' => ['Fora do ar', 'bg-red-100 text-red-800', '🔴'],
        'afetado' => ['Afetado (algo de que depende caiu)', 'bg-orange-100 text-orange-800', '🟠'],
        'manutencao' => ['Em manutenção', 'bg-amber-100 text-amber-800', '🛠'],
        'no_ar' => ['No ar', 'bg-green-100 text-green-800', '🟢'],
        'sem_monitor' => ['Sem monitoramento', 'bg-gray-100 text-gray-600', '⚪'],
    ];

    protected $attributes = ['criticality' => 'media'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function components(): HasMany
    {
        return $this->hasMany(ItServiceComponent::class);
    }

    public function monitors(): HasMany
    {
        return $this->hasMany(Monitor::class);
    }

    public function changes(): BelongsToMany
    {
        return $this->belongsToMany(ChangeRequest::class, 'change_request_it_service');
    }

    /** IDs dos componentes de um tipo (ex.: servidores). @return list<int> */
    public function componentIds(string $type): array
    {
        return $this->components->where('component_type', $type)->pluck('component_id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** Modelos dos componentes, agrupados por tipo. @return array<string, Collection> */
    public function componentModels(): array
    {
        $groups = [];
        foreach (self::COMPONENT_TYPES as $type => [$class]) {
            $ids = $this->componentIds($type);
            if ($ids) {
                $groups[$type] = $class::query()->findMany($ids);
            }
        }

        return $groups;
    }

    /** Serviços que dependem deste. */
    public function dependents(): Collection
    {
        return self::query()->whereIn('id', ItServiceComponent::where('component_type', 'servico')
            ->where('component_id', $this->id)->select('it_service_id'))->orderBy('name')->get();
    }

    /**
     * Situação agora: fora (monitor caiu), afetado (um serviço de que depende caiu),
     * manutenção (mudança em execução), no ar, ou sem monitoramento.
     *
     * @param  array<int, true>  $visited  evita laço infinito em dependências circulares
     */
    public function status(array $visited = []): string
    {
        $visited[$this->id] = true;
        $this->loadMissing(['monitors', 'components']);
        $monitors = $this->monitors->where('active', true);

        if ($monitors->contains('status', 'fora')) {
            return 'fora';
        }

        foreach (self::query()->findMany($this->componentIds('servico')) as $dependency) {
            if (! isset($visited[$dependency->id]) && in_array($dependency->status($visited), ['fora', 'afetado'], true)) {
                return 'afetado';
            }
        }

        if ($this->changes()->where('status', 'em_execucao')->exists()) {
            return 'manutencao';
        }

        return $monitors->isEmpty() ? 'sem_monitor' : 'no_ar';
    }

    public function criticalityLabel(): string
    {
        return self::CRITICALITIES[$this->criticality] ?? $this->criticality;
    }
}
