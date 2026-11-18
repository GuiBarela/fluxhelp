<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Aba "Contratos" do inventário: fornecedores, vigência, valor e aviso prévio.
 */
class ContractController extends Controller
{
    public function index(Request $request): View
    {
        $q = $request->input('q');

        $contracts = Contract::query()
            ->when($q, fn ($query) => $query->where(fn ($w) => $w->whereContains('name', $q)->orWhereContains('supplier', $q)))
            ->orderByRaw('ends_at IS NULL')->orderBy('ends_at')->get();

        return view('inventory.contracts.index', [
            'contracts' => $contracts,
            'monthlyTotal' => $contracts->filter(fn (Contract $c) => $c->ends_at === null || ! $c->ends_at->isPast() || $c->auto_renew)
                ->sum(fn (Contract $c) => (float) $c->monthly_value),
        ]);
    }

    public function create(): View
    {
        return view('inventory.contracts.form', ['contract' => new Contract]);
    }

    public function store(Request $request): RedirectResponse
    {
        Contract::create($this->validated($request));

        return redirect()->route('contracts.index')->with('status', 'Contrato cadastrado.');
    }

    public function edit(Contract $contract): View
    {
        return view('inventory.contracts.form', ['contract' => $contract]);
    }

    public function update(Request $request, Contract $contract): RedirectResponse
    {
        $contract->update($this->validated($request));

        return redirect()->route('contracts.index')->with('status', 'Contrato atualizado.');
    }

    public function destroy(Contract $contract): RedirectResponse
    {
        $contract->delete();

        return redirect()->route('contracts.index')->with('status', "Contrato “{$contract->name}” excluído.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'supplier' => ['required', 'string', 'max:255'],
            'kind' => ['required', Rule::in(array_keys(Contract::KINDS))],
            'starts_at' => ['nullable', 'date_format:Y-m-d'],
            'ends_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_at'],
            'monthly_value' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'notice_days' => ['nullable', 'integer', 'between:0,365'],
            'contact' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [], [
            'name' => 'objeto do contrato', 'supplier' => 'fornecedor', 'starts_at' => 'início', 'ends_at' => 'fim',
            'monthly_value' => 'valor mensal', 'notice_days' => 'aviso prévio',
        ]);

        $data['auto_renew'] = $request->boolean('auto_renew');
        $data['notice_days'] = (int) ($data['notice_days'] ?? 0);

        return $data;
    }
}
