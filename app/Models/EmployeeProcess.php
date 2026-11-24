<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Admissão ou desligamento de um funcionário, com a checklist da TI.
 * No desligamento, a checklist já lista o que está com a pessoa: equipamentos, licenças,
 * e-mail e o acesso ao painel — para nada ficar esquecido.
 */
#[Fillable(['type', 'person_name', 'employee_id', 'sector_id', 'job_title', 'effective_date', 'notes', 'status', 'ticket_id', 'created_by', 'completed_at', 'anonymized_at', 'anonymized_by'])]
class EmployeeProcess extends Model
{
    public const TYPES = [
        'admissao' => 'Admissão',
        'desligamento' => 'Desligamento',
    ];

    public const STATUSES = [
        'aberto' => 'Em andamento',
        'concluido' => 'Concluído',
        'cancelado' => 'Cancelado',
    ];

    protected $attributes = ['status' => 'aberto'];

    protected function casts(): array
    {
        return ['effective_date' => 'date', 'completed_at' => 'datetime', 'anonymized_at' => 'datetime'];
    }

    public function anonymizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'anonymized_by');
    }

    /** Desligamento concluído e ainda não anonimizado: pode anonimizar. */
    public function canBeAnonymized(): bool
    {
        return ! $this->isAdmission() && $this->status === 'concluido' && $this->anonymized_at === null;
    }

    public function items(): HasMany
    {
        return $this->hasMany(EmployeeProcessItem::class)->orderBy('sort')->orderBy('id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'aberto');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function isAdmission(): bool
    {
        return $this->type === 'admissao';
    }

    /** "3/8" */
    public function progressLabel(): string
    {
        return $this->items->whereNotNull('done_at')->count().'/'.$this->items->count();
    }

    /**
     * Itens da checklist. Admissão: o padrão para quem chega. Desligamento: o que a pessoa tem hoje.
     *
     * @return list<array{title: string, link: ?string}>
     */
    public function defaultChecklist(): array
    {
        if ($this->isAdmission()) {
            return [
                ['title' => 'Criar a conta de e-mail', 'link' => null],
                ['title' => 'Criar o usuário no painel (setor certo)', 'link' => route('admin.users.create')],
                ['title' => 'Cadastrar no diretório de funcionários (ramal, cargo)', 'link' => route('employees.create')],
                ['title' => 'Separar, configurar e entregar o equipamento (registrar no ativo)', 'link' => route('assets.index')],
                ['title' => 'Atribuir as licenças necessárias (ex.: Office)', 'link' => route('licenses.index')],
                ['title' => 'Liberar acesso às pastas e sistemas do setor', 'link' => null],
                ['title' => 'Configurar impressora, telefone/ramal e VPN (se precisar)', 'link' => null],
                ['title' => 'Explicar como abrir chamados e onde fica a base de conhecimento', 'link' => route('knowledge.index')],
            ];
        }

        $items = [];
        $employee = $this->employee?->loadMissing(['assets', 'user']);

        foreach ($employee?->assets ?? [] as $asset) {
            $items[] = ['title' => "Recolher o equipamento {$asset->label()}", 'link' => route('assets.show', $asset)];
        }
        foreach (LicenseAssignment::with('license')->where('employee_id', $employee?->id ?? 0)->get() as $seat) {
            $items[] = ['title' => "Liberar a licença {$seat->license->name}", 'link' => route('licenses.show', $seat->license)];
        }
        if ($employee?->email) {
            $items[] = ['title' => "E-mail {$employee->email}: trocar a senha e redirecionar/arquivar", 'link' => null];
        }
        if ($employee?->user) {
            $items[] = ['title' => "Desativar o acesso ao painel ({$employee->user->email})", 'link' => route('admin.users.edit', $employee->user)];
        }

        return [
            ...$items,
            ['title' => 'Fazer backup dos arquivos da pessoa (e repassar ao gestor, se pedido)', 'link' => null],
            ['title' => 'Remover acessos a pastas, sistemas, VPN e serviços externos', 'link' => null],
            ['title' => 'Marcar a ficha como inativa no diretório de funcionários', 'link' => $employee ? route('employees.edit', $employee) : null],
        ];
    }
}
