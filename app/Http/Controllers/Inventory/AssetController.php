<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\AssetStatus;
use App\Enums\AssetType;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Employee;
use App\Support\Spreadsheet\SpreadsheetExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AssetController extends Controller
{
    public function index(Request $request): View
    {
        $assets = $this->listQuery($request)
            ->paginate(25)
            ->withQueryString();

        $totals = Asset::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('inventory.assets.index', compact('assets', 'totals'));
    }

    /** Baixa a listagem (com os mesmos filtros da tela) como planilha. */
    public function export(Request $request, string $format): StreamedResponse
    {
        $rows = $this->listQuery($request)->lazy()->map(fn (Asset $a) => [
            $a->tag, $a->name, $a->type->label(), $a->status->label(), $a->brand, $a->model, $a->serial_number,
            $a->employee?->name, $a->location, $a->purchase_date?->format('d/m/Y'),
            $a->purchase_value === null ? null : (float) $a->purchase_value, $a->warranty_until?->format('d/m/Y'),
        ]);

        return SpreadsheetExport::download('ativos-'.now()->format('Y-m-d'), [
            'Patrimônio', 'Nome', 'Tipo', 'Status', 'Marca', 'Modelo', 'Nº de série',
            'Responsável', 'Local', 'Data da compra', 'Valor da compra', 'Garantia até',
        ], $rows, $format);
    }

    private function listQuery(Request $request): Builder
    {
        return Asset::query()
            ->with('employee')
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($q) => $q
                ->whereContains('tag', $t)
                ->orWhereContains('name', $t)
                ->orWhereContains('serial_number', $t)
                ->orWhereHas('employee', fn ($q) => $q->whereContains('name', $t))))
            ->when(AssetType::tryFrom((string) $request->input('tipo')), fn ($q, $t) => $q->where('type', $t))
            ->when(AssetStatus::tryFrom((string) $request->input('status')), fn ($q, $s) => $q->where('status', $s),
                fn ($q) => $q->where('status', '!=', AssetStatus::Baixado)) // baixados só quando filtrados
            ->orderBy('tag');
    }

    public function create(): View
    {
        return $this->form(new Asset(['status' => AssetStatus::Estoque]));
    }

    public function store(Request $request): RedirectResponse
    {
        $asset = DB::transaction(function () use ($request) {
            $asset = Asset::create($this->validated($request));
            $asset->logEvent($request->user(), 'Ativo cadastrado'.($asset->employee ? " com {$asset->employee->name}" : ''));

            return $asset;
        });

        return redirect()->route('assets.show', $asset)->with('status', "Ativo {$asset->tag} cadastrado.");
    }

    public function show(Asset $asset): View
    {
        $asset->load(['employee', 'events.user', 'tickets.requester']);
        $recentTickets = $asset->tickets->where('created_at', '>=', now()->subYear())->count();

        return view('inventory.assets.show', compact('asset', 'recentTickets'));
    }

    public function edit(Asset $asset): View
    {
        return $this->form($asset);
    }

    public function update(Request $request, Asset $asset): RedirectResponse
    {
        $data = $this->validated($request, $asset);
        $user = $request->user();

        DB::transaction(function () use ($asset, $data, $user) {
            $asset->fill($data);

            // Registra no histórico as mudanças que importam para auditoria.
            if ($asset->isDirty('employee_id')) {
                $novo = Employee::find($asset->employee_id)?->name;
                $asset->logEvent($user, $novo ? "Entregue para {$novo}" : 'Devolvido (sem responsável)');
            }
            if ($asset->isDirty('status')) {
                $asset->logEvent($user, "Situação alterada para “{$asset->status->label()}”");
            }
            if ($asset->isDirty('location')) {
                $asset->logEvent($user, 'Local alterado para '.($asset->location ?: '—'));
            }

            $asset->save();
        });

        return redirect()->route('assets.show', $asset)->with('status', 'Ativo atualizado.');
    }

    private function form(Asset $asset): View
    {
        return view('inventory.assets.form', [
            'asset' => $asset,
            'employees' => Employee::active()->with('sector:id,name')->orderBy('name')->get(['id', 'name', 'sector_id']),
        ]);
    }

    private function validated(Request $request, ?Asset $asset = null): array
    {
        $data = $request->validate([
            'tag' => ['required', 'string', 'max:50', Rule::unique('assets')->ignore($asset)],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(AssetType::class)],
            'status' => ['required', Rule::enum(AssetStatus::class)],
            'brand' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'employee_id' => ['nullable', 'exists:employees,id'],
            'location' => ['nullable', 'string', 'max:255'],
            'purchase_date' => ['nullable', 'date_format:Y-m-d'],
            'purchase_value' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'warranty_until' => ['nullable', 'date_format:Y-m-d'],
            'specs' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        // Ativo baixado ou em estoque não fica com ninguém.
        if (in_array($data['status'], [AssetStatus::Baixado->value, AssetStatus::Estoque->value], true)) {
            $data['employee_id'] = null;
        }

        return $data;
    }
}
