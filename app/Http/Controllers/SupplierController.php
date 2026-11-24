<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\PurchaseRequest;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Fornecedores: Compras cadastra; quem acompanha todas as compras consulta. */
class SupplierController extends Controller
{
    private function manages(Request $request): bool
    {
        return $request->user()->hasPermission(Permission::Purchasing);
    }

    private function authorizeView(Request $request): void
    {
        abort_unless(PurchaseRequest::seesAll($request->user()), 403);
    }

    public function index(Request $request): View
    {
        $this->authorizeView($request);

        $suppliers = Supplier::query()->withCount('purchases')->withAvg('ratings', 'delivery')->withAvg('ratings', 'quality')->withCount('ratings')
            ->when(! $request->boolean('inativos'), fn ($q) => $q->active())
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->whereContains('name', $t)->orWhereContains('category', $t)->orWhereContains('document', $t)))
            ->orderBy('name')->get();

        return view('suppliers.index', ['suppliers' => $suppliers, 'manages' => $this->manages($request)]);
    }

    public function create(Request $request): View
    {
        abort_unless($this->manages($request), 403);

        return view('suppliers.form', ['supplier' => new Supplier]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        $supplier = Supplier::create($this->validated($request));

        return redirect()->route('suppliers.show', $supplier)->with('status', 'Fornecedor cadastrado.');
    }

    public function show(Request $request, Supplier $supplier): View
    {
        $this->authorizeView($request);

        return view('suppliers.show', [
            'supplier' => $supplier->loadAvg('ratings', 'delivery')->loadAvg('ratings', 'quality'),
            'ratings' => $supplier->ratings()->with(['user:id,name', 'purchase:id,title'])->limit(30)->get(),
            'purchases' => $supplier->purchases()->with('sector:id,name')->latest('id')->limit(30)->get(),
            'manages' => $this->manages($request),
        ]);
    }

    public function edit(Request $request, Supplier $supplier): View
    {
        abort_unless($this->manages($request), 403);

        return view('suppliers.form', ['supplier' => $supplier]);
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        $supplier->update($this->validated($request) + ['active' => $request->boolean('active')]);

        return redirect()->route('suppliers.show', $supplier)->with('status', 'Fornecedor atualizado.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'document' => ['nullable', 'string', 'max:20'],
            'category' => ['nullable', 'string', 'max:100'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'website' => ['nullable', 'url', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [], ['name' => 'nome', 'document' => 'CNPJ/CPF', 'website' => 'site']);
    }
}
