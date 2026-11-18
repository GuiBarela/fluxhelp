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
        ]);
    }

    /** Baixa o diretório (com os mesmos filtros da tela) como planilha. */
    public function export(Request $request, string $format): StreamedResponse
    {
        $canManage = Gate::allows('funcionarios.editar');

        $rows = $this->listQuery($request, $canManage)->lazy()->map(fn (Employee $e) => array_merge(
            [$e->name, $e->department, $e->job_title, $e->email, $e->phone, $e->extension],
            $canManage ? [$e->active ? 'Ativo' : 'Inativo'] : [],
        ));

        return SpreadsheetExport::download('funcionarios-'.now()->format('Y-m-d'), array_merge(
            ['Nome', 'Setor', 'Cargo', 'E-mail', 'Telefone', 'Ramal'],
            $canManage ? ['Situação'] : [],
        ), $rows, $format);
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
