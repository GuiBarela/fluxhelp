<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\CompanyAsset;
use App\Models\Employee;
use App\Models\Sector;
use App\Support\Spreadsheet\SpreadsheetExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Patrimônio fora da TI (rotina "patrimonio"; a diretoria consulta). Equipamentos de TI continuam no Inventário. */
class CompanyAssetController extends Controller
{
    private function manages(Request $request): bool
    {
        return $request->user()->hasPermission(Permission::Patrimony);
    }

    private function authorizeView(Request $request): void
    {
        abort_unless($this->manages($request) || $request->user()->hasPermission(Permission::Executive), 403);
    }

    public function index(Request $request): View
    {
        $this->authorizeView($request);
        $base = CompanyAsset::query()->where('status', '!=', 'baixado');

        return view('patrimony.index', [
            'assets' => $this->listQuery($request)->paginate(30)->withQueryString(),
            'totals' => [
                'count' => (clone $base)->count(),
                'value' => (float) (clone $base)->sum('purchase_value'),
                'maintenance' => (clone $base)->where('status', 'manutencao')->count(),
                'warranty' => (clone $base)->whereNotNull('warranty_until')->whereBetween('warranty_until', [today(), today()->addDays(60)])->count(),
            ],
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
            'manages' => $this->manages($request),
        ]);
    }

    public function export(Request $request, string $format): StreamedResponse
    {
        $this->authorizeView($request);
        $rows = $this->listQuery($request)->lazy()->map(fn (CompanyAsset $a) => [
            $a->tag, $a->name, $a->categoryLabel(), $a->statusLabel(), $a->sector?->name, $a->location, $a->employee?->name,
            $a->brand, $a->model, $a->serial_number, $a->purchase_date?->format('d/m/Y'),
            $a->purchase_value === null ? null : (float) $a->purchase_value, $a->warranty_until?->format('d/m/Y'),
        ]);

        return SpreadsheetExport::download('patrimonio-'.now()->format('Y-m-d'), [
            'Etiqueta', 'Nome', 'Categoria', 'Situação', 'Setor', 'Local', 'Responsável', 'Marca', 'Modelo', 'Nº de série', 'Data da compra', 'Valor', 'Garantia até',
        ], $rows, $format);
    }

    private function listQuery(Request $request): Builder
    {
        return CompanyAsset::query()->with(['sector:id,name', 'employee:id,name'])
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->whereContains('tag', $t)->orWhereContains('name', $t)
                ->orWhereContains('location', $t)->orWhereContains('serial_number', $t)))
            ->when(isset(CompanyAsset::CATEGORIES[$request->input('categoria')]), fn ($q) => $q->where('category', $request->input('categoria')))
            ->when($request->integer('setor'), fn ($q, $id) => $q->where('sector_id', $id))
            ->when(isset(CompanyAsset::STATUSES[$request->input('situacao')]), fn ($q) => $q->where('status', $request->input('situacao')),
                fn ($q) => $q->where('status', '!=', 'baixado'))
            ->orderBy('tag');
    }

    public function create(Request $request): View
    {
        abort_unless($this->manages($request), 403);

        return $this->form(new CompanyAsset(['tag' => CompanyAsset::nextTag()]));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        $asset = DB::transaction(function () use ($request) {
            $asset = CompanyAsset::create($this->validated($request));
            $asset->logEvent($request->user(), 'Cadastrado'.($asset->location ? " em {$asset->location}" : ''));

            return $asset;
        });

        return redirect()->route('patrimony.show', $asset)->with('status', "{$asset->tag} cadastrado.");
    }

    public function show(Request $request, CompanyAsset $patrimony): View
    {
        $this->authorizeView($request);

        return view('patrimony.show', [
            'asset' => $patrimony->load(['sector:id,name', 'employee:id,name', 'events.user:id,name']),
            'manages' => $this->manages($request),
        ]);
    }

    public function edit(Request $request, CompanyAsset $patrimony): View
    {
        abort_unless($this->manages($request), 403);

        return $this->form($patrimony);
    }

    public function update(Request $request, CompanyAsset $patrimony): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        $asset = $patrimony;
        $asset->fill($this->validated($request, $asset));
        $user = $request->user();

        DB::transaction(function () use ($asset, $user) {
            if ($asset->isDirty('location')) {
                $asset->logEvent($user, 'Mudou de local para '.($asset->location ?: '—'));
            }
            if ($asset->isDirty('sector_id')) {
                $asset->logEvent($user, 'Passou para o setor '.(Sector::find($asset->sector_id)?->name ?? '—'));
            }
            if ($asset->isDirty('employee_id')) {
                $asset->logEvent($user, ($name = Employee::find($asset->employee_id)?->name) ? "Responsável: {$name}" : 'Sem responsável');
            }
            if ($asset->isDirty('status')) {
                $asset->logEvent($user, "Situação: {$asset->statusLabel()}");
            }
            $asset->save();
        });

        return redirect()->route('patrimony.show', $asset)->with('status', 'Bem atualizado.');
    }

    private function form(CompanyAsset $asset): View
    {
        return view('patrimony.form', [
            'asset' => $asset,
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
            'employees' => Employee::active()->orderBy('name')->get(['id', 'name']),
            'locations' => CompanyAsset::whereNotNull('location')->distinct()->orderBy('location')->pluck('location'),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?CompanyAsset $asset = null): array
    {
        return $request->validate([
            'tag' => ['required', 'string', 'max:50', Rule::unique('company_assets')->ignore($asset)],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(array_keys(CompanyAsset::CATEGORIES))],
            'status' => ['required', Rule::in(array_keys(CompanyAsset::STATUSES))],
            'sector_id' => ['nullable', 'exists:sectors,id'],
            'employee_id' => ['nullable', 'exists:employees,id'],
            'location' => ['nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'purchase_date' => ['nullable', 'date_format:Y-m-d'],
            'purchase_value' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'warranty_until' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [], ['tag' => 'etiqueta', 'name' => 'nome', 'category' => 'categoria', 'status' => 'situação', 'purchase_value' => 'valor']);
    }
}
