<?php

namespace App\Http\Controllers;

use App\Models\Sector;
use App\Models\SectorBudget;
use App\Support\PurchaseWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Orçamento de compras por setor (rotina "diretoria"): quanto cada setor pode gastar no ano. */
class SectorBudgetController extends Controller
{
    public function index(Request $request): View
    {
        $year = $this->year($request);

        $rows = Sector::orderBy('name')->get(['id', 'name'])->map(fn (Sector $s) => ['sector' => $s] + PurchaseWorkflow::budgetUsage($s->id, $year));

        return view('budgets.index', [
            'year' => $year,
            'rows' => $rows,
            'totals' => [
                'amount' => $rows->sum('amount'),
                'spent' => $rows->sum('spent'),
                'pending' => $rows->sum('pending'),
            ],
            // Parte do ano já passada: para comparar o gasto com o "esperado até agora".
            'elapsed' => $year < now()->year ? 1.0 : ($year > now()->year ? 0.0 : round(now()->dayOfYear / (now()->isLeapYear() ? 366 : 365), 3)),
        ]);
    }

    /** budgets[sector_id] = valor (vazio = sem orçamento definido). */
    public function save(Request $request): RedirectResponse
    {
        $year = $this->year($request);
        $data = $request->validate([
            'budgets' => ['array'],
            'budgets.*' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
        ], [], ['budgets.*' => 'orçamento']);

        $sectorIds = Sector::pluck('id')->all();
        $changed = 0;
        foreach ($data['budgets'] ?? [] as $sectorId => $amount) {
            if (! in_array((int) $sectorId, $sectorIds, true)) {
                continue;
            }
            $current = SectorBudget::where('sector_id', $sectorId)->where('year', $year)->first();

            if ($amount === null || $amount === '') {
                if ($current) {
                    $current->delete();
                    $changed++;
                }

                continue;
            }

            if (! $current || (float) $current->amount !== (float) $amount) {
                // Valor novo: os avisos de 80% e 100% voltam a valer.
                SectorBudget::updateOrCreate(
                    ['sector_id' => $sectorId, 'year' => $year],
                    ['amount' => $amount, 'alerted_80_at' => null, 'alerted_100_at' => null],
                );
                $changed++;
            }
        }

        return redirect()->route('budgets.index', ['ano' => $year])
            ->with('status', $changed ? "Orçamento de {$year} salvo ({$changed} setor(es) alterado(s))." : 'Nenhuma alteração para salvar.');
    }

    private function year(Request $request): int
    {
        $year = $request->integer('ano', now()->year);

        return $year >= 2020 && $year <= now()->year + 1 ? $year : now()->year;
    }
}
