<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Employee;
use App\Models\License;
use App\Models\LicenseAssignment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Aba "Licenças" do inventário: cadastro, vagas em uso e atribuições.
 */
class LicenseController extends Controller
{
    public function index(Request $request): View
    {
        $q = $request->input('q');

        $licenses = License::withCount('assignments')
            ->when($q, fn ($query) => $query->where(fn ($w) => $w->whereContains('name', $q)->orWhereContains('vendor', $q)))
            ->orderBy('name')->get();

        return view('inventory.licenses.index', [
            'licenses' => $licenses,
            'yearlyTotal' => $licenses->sum(fn (License $l) => $l->yearlyCost() ?? 0),
        ]);
    }

    public function create(): View
    {
        return view('inventory.licenses.form', ['license' => new License(['kind' => 'assinatura', 'billing' => 'anual'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $license = License::create($this->validated($request));

        return redirect()->route('licenses.show', $license)->with('status', 'Licença cadastrada. Agora atribua as vagas.');
    }

    public function show(License $license): View
    {
        $license->load(['assignments.employee', 'assignments.asset'])->loadCount('assignments');

        return view('inventory.licenses.show', [
            'license' => $license,
            'employees' => Employee::where('active', true)->orderBy('name')->get(['id', 'name']),
            'assets' => Asset::orderBy('tag')->get(['id', 'tag', 'name']),
        ]);
    }

    public function edit(License $license): View
    {
        return view('inventory.licenses.form', ['license' => $license]);
    }

    public function update(Request $request, License $license): RedirectResponse
    {
        $data = $this->validated($request, $license);

        // Campo da chave em branco = mantém a atual (ela não volta para o formulário).
        if (! filled($data['license_key'] ?? null)) {
            unset($data['license_key']);
        }
        if ($request->boolean('remove_key')) {
            $data['license_key'] = null;
        }

        $license->update($data);

        return redirect()->route('licenses.show', $license)->with('status', 'Licença atualizada.');
    }

    public function destroy(License $license): RedirectResponse
    {
        $license->delete();

        return redirect()->route('licenses.index')->with('status', "Licença “{$license->name}” excluída.");
    }

    /** Ocupa uma vaga com uma pessoa ou um equipamento. */
    public function assign(Request $request, License $license): RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => ['nullable', 'required_without:asset_id', 'prohibits:asset_id', 'exists:employees,id'],
            'asset_id' => ['nullable', 'required_without:employee_id', 'exists:assets,id'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [
            'employee_id.required_without' => 'Escolha uma pessoa ou um equipamento.',
            'asset_id.required_without' => 'Escolha uma pessoa ou um equipamento.',
            'employee_id.prohibits' => 'Escolha só um: pessoa ou equipamento.',
        ]);

        DB::transaction(function () use ($license, $data) {
            // Trava a licença: duas atribuições ao mesmo tempo não passam do limite.
            $locked = License::lockForUpdate()->findOrFail($license->id);

            if ($locked->isFull()) {
                throw ValidationException::withMessages(['assign' => "Todas as {$locked->seats} vagas estão em uso. Libere uma ou aumente a quantidade."]);
            }

            $holder = isset($data['employee_id']) ? ['employee_id' => $data['employee_id']] : ['asset_id' => $data['asset_id']];
            if ($locked->assignments()->where($holder)->exists()) {
                throw ValidationException::withMessages(['assign' => 'Essa licença já está atribuída a quem você escolheu.']);
            }

            $locked->assignments()->create($holder + ['notes' => $data['notes'] ?? null]);
        });

        return back()->with('status', 'Vaga atribuída.');
    }

    public function unassign(License $license, LicenseAssignment $assignment): RedirectResponse
    {
        $assignment->delete();

        return back()->with('status', "Vaga de {$assignment->holderName()} liberada.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?License $license = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'vendor' => ['nullable', 'string', 'max:255'],
            'kind' => ['required', Rule::in(array_keys(License::KINDS))],
            'seats' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'license_key' => ['nullable', 'string', 'max:5000'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'billing' => ['nullable', 'required_with:cost', Rule::in(array_keys(License::BILLING))],
            'purchased_at' => ['nullable', 'date_format:Y-m-d'],
            'expires_at' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], ['billing.required_with' => 'Diga se o valor é por mês, por ano ou único.'], [
            'name' => 'nome', 'seats' => 'quantidade de vagas', 'cost' => 'valor', 'expires_at' => 'vencimento',
        ]);

        // Não deixa reduzir as vagas para menos do que já está em uso.
        if ($license && isset($data['seats']) && $data['seats'] < $license->assignments()->count()) {
            throw ValidationException::withMessages(['seats' => 'Há '.$license->assignments()->count().' vagas em uso. Libere algumas antes de reduzir.']);
        }

        return $data;
    }
}
