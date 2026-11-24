<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Sector;
use App\Models\User;
use App\Support\Spreadsheet\SpreadsheetExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Diretório: quem tem "Consultar funcionários" visualiza; quem tem "Editar funcionários"
 * cria e edita (as rotas usam can:funcionarios.ver e can:funcionarios.editar).
 */
class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        $canManage = Gate::allows('funcionarios.editar');

        $employees = $this->listQuery($request, $canManage)
            ->paginate(25)
            ->withQueryString();

        return view('employees.index', [
            'employees' => $employees,
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
            'canManage' => $canManage,
            'locationCounts' => $this->locationCounts($canManage && $request->boolean('inativos')),
        ]);
    }

    /**
     * Quantos funcionários em cada local (para as abas). "" = sem local.
     *
     * @return array<string, int>
     */
    private function locationCounts(bool $withInactive): array
    {
        $counts = Employee::query()->when(! $withInactive, fn ($q) => $q->active())
            ->selectRaw('location, count(*) as total')->groupBy('location')->pluck('total', 'location');

        $tabs = [];
        foreach (Employee::locations() as $location) {
            $tabs[$location] = (int) ($counts[$location] ?? 0);
        }
        $tabs[''] = (int) $counts->filter(fn ($n, $loc) => ! in_array($loc, Employee::locations(), true))->sum();

        return $tabs;
    }

    /** Baixa o diretório (com os mesmos filtros da tela) como planilha. */
    public function export(Request $request, string $format): StreamedResponse
    {
        $canManage = Gate::allows('funcionarios.editar');

        $rows = $this->listQuery($request, $canManage)->lazy()->map(fn (Employee $e) => array_merge(
            [$e->name, $e->location, $e->department, $e->job_title, $e->email, $e->phone, $e->extension],
            $canManage ? [$e->active ? 'Ativo' : 'Inativo'] : [],
        ));

        return SpreadsheetExport::download('funcionarios-'.now()->format('Y-m-d'), array_merge(
            ['Nome', 'Local', 'Setor', 'Cargo', 'E-mail', 'Telefone', 'Ramal'],
            $canManage ? ['Situação'] : [],
        ), $rows, $format);
    }

    /** Lista de ramais: só quem tem ramal, agrupada por setor (cabe numa folha para imprimir). */
    public function extensions(Request $request): View
    {
        $location = $this->locationFilter($request);
        $employees = Employee::active()->with('sector:id,name')
            ->whereNotNull('extension')->where('extension', '!=', '')
            ->when($location !== null, fn ($q) => $location === '' ? $q->whereNull('location') : $q->where('location', $location))
            ->orderBy('name')
            ->get(['id', 'name', 'sector_id', 'location', 'job_title', 'extension', 'email']);

        return view('employees.extensions', [
            'groups' => $employees->groupBy(fn (Employee $e) => $e->sector?->name ?? 'Sem setor')->sortKeys(),
            'total' => $employees->count(),
            'location' => $location,
        ]);
    }

    /** ?local=Contagem | ?local=sem (sem local) | nada = todos. */
    private function locationFilter(Request $request): ?string
    {
        $value = (string) $request->input('local');

        return match (true) {
            $value === 'sem' => '',
            in_array($value, Employee::locations(), true) => $value,
            default => null,
        };
    }

    /** Organograma: árvore pelo "gestor imediato"; quem não tem gestor fica no topo. Também a visão por setor. */
    public function orgChart(Request $request): View
    {
        $employees = Employee::active()->with('sector:id,name,manager_id')
            ->orderBy('name')
            ->get(['id', 'name', 'sector_id', 'manager_id', 'job_title', 'extension', 'email', 'user_id']);

        $ids = $employees->pluck('id')->flip();
        // Gestor inativo ou fora da lista: a pessoa sobe para o topo.
        $children = $employees->groupBy(fn (Employee $e) => $e->manager_id !== null && isset($ids[$e->manager_id]) ? $e->manager_id : 0);
        $hasHierarchy = $employees->contains(fn (Employee $e) => $e->manager_id !== null);

        // Raízes com equipe primeiro (diretoria / gestores), depois as demais.
        $roots = ($children[0] ?? collect())->sortBy(fn (Employee $e) => isset($children[$e->id]) ? 0 : 1)->values();

        return view('employees.org-chart', [
            'view' => $request->input('ver') === 'setores' || ! $hasHierarchy ? 'setores' : 'hierarquia',
            'hasHierarchy' => $hasHierarchy,
            'roots' => $roots,
            'children' => $children,
            'bySector' => $employees->groupBy(fn (Employee $e) => $e->sector?->name ?? 'Sem setor')->sortKeys(),
            'total' => $employees->count(),
            'canManage' => Gate::allows('funcionarios.editar'),
        ]);
    }

    private function listQuery(Request $request, bool $canManage): Builder
    {
        return Employee::query()
            ->with('sector')
            ->when(! $canManage || ! $request->boolean('inativos'), fn ($q) => $q->active())
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($q) => $q
                ->whereContains('name', $t)
                ->orWhereContains('email', $t)
                ->orWhereContains('extension', $t)
                ->orWhereContains('job_title', $t)))
            ->when($request->integer('setor'), fn ($q, $sectorId) => $q->where('sector_id', $sectorId))
            ->when($this->locationFilter($request), fn ($q, $loc) => $q->where('location', $loc))
            ->when($this->locationFilter($request) === '', fn ($q) => $q->whereNull('location'))
            ->orderBy('name');
    }

    public function create(): View
    {
        return $this->form(new Employee);
    }

    public function store(Request $request): RedirectResponse
    {
        Employee::create($this->validated($request));

        return redirect()->route('employees.index')->with('status', 'Funcionário cadastrado.');
    }

    public function edit(Employee $employee): View
    {
        return $this->form($employee);
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $employee->update($this->validated($request, $employee));

        return redirect()->route('employees.index')->with('status', 'Dados atualizados.');
    }

    private function form(Employee $employee): View
    {
        return view('employees.form', [
            'employee' => $employee,
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
            'managers' => Employee::active()->whereKeyNot($employee->id ?? 0)->orderBy('name')->get(['id', 'name', 'job_title']),
            // Contas do sistema ainda não vinculadas a outro funcionário
            'users' => User::orderBy('name')
                ->whereDoesntHave('employee', fn ($q) => $q->whereKeyNot($employee->id ?? 0))
                ->get(['id', 'name', 'email']),
        ]);
    }

    private function validated(Request $request, ?Employee $employee = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sector_id' => ['nullable', 'exists:sectors,id'],
            'location' => ['nullable', Rule::in(Employee::locations())],
            'manager_id' => ['nullable', 'exists:employees,id',
                function ($attribute, $value, $fail) use ($employee) {
                    if ($value !== null && ($employee ?? new Employee)->wouldCreateCycle((int) $value)) {
                        $fail('Esse gestor responde (direta ou indiretamente) a esta pessoa. Escolha outro.');
                    }
                }],
            'job_title' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('employees')->ignore($employee)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9 ()+\-.]+$/'],
            'extension' => ['nullable', 'string', 'max:10', 'regex:/^[0-9]+$/'],
            'user_id' => ['nullable', 'exists:users,id', Rule::unique('employees')->ignore($employee)],
        ], [
            'phone.regex' => 'Use só números, espaços, parênteses, + e -.',
            'extension.regex' => 'O ramal deve conter só números.',
        ]);

        return $data + ['active' => $request->boolean('active')];
    }
}
