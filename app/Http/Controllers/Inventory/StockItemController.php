<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Support\Spreadsheet\SpreadsheetExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StockItemController extends Controller
{
    public function index(Request $request): View
    {
        $items = $this->listQuery($request)
            ->paginate(30)
            ->withQueryString();

        return view('inventory.stock.index', [
            'items' => $items,
            'lowCount' => StockItem::low()->count(),
        ]);
    }

    /** Baixa a listagem (com os mesmos filtros da tela) como planilha. */
    public function export(Request $request, string $format): StreamedResponse
    {
        $rows = $this->listQuery($request)->lazy()->map(fn (StockItem $i) => [
            $i->name, $i->category, $i->quantity, $i->unit, $i->min_quantity,
            $i->quantity <= $i->min_quantity ? 'Sim' : 'Não', $i->location,
        ]);

        return SpreadsheetExport::download('estoque-'.now()->format('Y-m-d'), [
            'Item', 'Categoria', 'Quantidade', 'Unidade', 'Mínimo', 'Estoque baixo', 'Local',
        ], $rows, $format);
    }

    private function listQuery(Request $request): Builder
    {
        return StockItem::query()
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($q) => $q
                ->whereContains('name', $t)->orWhereContains('category', $t)))
            ->when($request->boolean('baixo'), fn ($q) => $q->low())
            ->orderBy('name');
    }

    public function create(): View
    {
        return view('inventory.stock.form', ['item' => new StockItem]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $initial = (int) ($request->validate(['initial_quantity' => ['nullable', 'integer', 'min:0', 'max:1000000']])['initial_quantity'] ?? 0);

        $item = DB::transaction(function () use ($data, $initial, $request) {
            $item = StockItem::create($data);

            if ($initial > 0) {
                $item->movements()->create([
                    'user_id' => $request->user()->id,
                    'type' => 'entrada',
                    'quantity' => $initial,
                    'reason' => 'Saldo inicial',
                ]);
                $item->forceFill(['quantity' => $initial])->save();
            }

            return $item;
        });

        return redirect()->route('stock.show', $item)->with('status', 'Item cadastrado.');
    }

    public function show(StockItem $item): View
    {
        return view('inventory.stock.show', [
            'item' => $item,
            'movements' => $item->movements()->with(['user', 'employee'])->paginate(20),
            'employees' => Employee::active()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function edit(StockItem $item): View
    {
        return view('inventory.stock.form', compact('item'));
    }

    public function update(Request $request, StockItem $item): RedirectResponse
    {
        $item->update($this->validated($request, $item));

        return redirect()->route('stock.show', $item)->with('status', 'Item atualizado.');
    }

    /** Entrada ou saída de estoque. O saldo nunca fica negativo. */
    public function move(Request $request, StockItem $item): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['entrada', 'saida'])],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'employee_id' => ['nullable', 'exists:employees,id'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $ok = DB::transaction(function () use ($item, $data, $request) {
            // Trava a linha para duas saídas simultâneas não "furarem" o saldo.
            $fresh = StockItem::whereKey($item->id)->lockForUpdate()->first();
            $delta = $data['type'] === 'entrada' ? $data['quantity'] : -$data['quantity'];

            if ($fresh->quantity + $delta < 0) {
                return false;
            }

            // Atenção: no "+" de arrays vale a chave da ESQUERDA, por isso os valores fixos vêm primeiro.
            StockMovement::create([
                'stock_item_id' => $fresh->id,
                'user_id' => $request->user()->id,
                'employee_id' => $data['type'] === 'saida' ? ($data['employee_id'] ?? null) : null,
            ] + $data);
            $fresh->forceFill(['quantity' => $fresh->quantity + $delta])->save();

            return true;
        });

        if (! $ok) {
            return back()->withErrors(['quantity' => "Saldo insuficiente: há apenas {$item->quantity} {$item->unit} em estoque."])->withInput();
        }

        return back()->with('status', $data['type'] === 'entrada' ? 'Entrada registrada.' : 'Saída registrada.');
    }

    private function validated(Request $request, ?StockItem $item = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('stock_items')->ignore($item)],
            'category' => ['nullable', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:10'],
            'min_quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'location' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }
}
