<?php

namespace App\Support;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\Contract;
use App\Models\License;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Custos de TI: o que é pago todo mês (licenças e contratos), quanto cada setor custa
 * (licenças em uso, divididas por vaga), vagas pagas sem uso, compras de equipamentos
 * e o que vence ou renova nos próximos dias.
 *
 * Licença: "Valor" é o total da licença no período da cobrança (mês ou ano);
 * pagamento único não é recorrente (entra em compras, pelo ano da compra).
 */
class ItCosts
{
    /**
     * @return array{
     *   monthly: float, yearly: float, licensesMonthly: float, contractsMonthly: float, unusedMonthly: float,
     *   licenses: Collection, contracts: Collection, bySector: Collection, byKind: Collection,
     *   purchases: array{year: int, total: float, byType: Collection, count: int}, assetValue: float, upcoming: Collection
     * }
     */
    public static function summary(int $days = 90): array
    {
        $licenses = License::with(['assignments.employee.sector', 'assignments.asset.employee.sector'])->withCount('assignments')->orderBy('name')->get()
            ->map(function (License $l) {
                $monthly = match ($l->billing) {
                    'mensal' => (float) $l->cost,
                    'anual' => (float) $l->cost / 12,
                    default => 0.0,
                };
                $used = $l->assignments_count;
                $seats = $l->seats ?? max($used, 1);
                $perSeat = $seats > 0 ? $monthly / $seats : 0.0;

                return [
                    'license' => $l,
                    'monthly' => round($monthly, 2),
                    'used' => $used,
                    'seats' => $l->seats,
                    'perSeat' => round($perSeat, 2),
                    'unused' => $l->seats !== null ? round(max($l->seats - $used, 0) * $perSeat, 2) : 0.0,
                ];
            });

        $contracts = Contract::query()
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', today()))
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', today()))
            ->orderBy('name')->get()
            ->map(fn (Contract $c) => ['contract' => $c, 'monthly' => round((float) $c->monthly_value, 2)]);

        // Por setor: cada vaga em uso de uma licença recorrente vai para o setor de quem usa.
        $bySector = collect();
        foreach ($licenses as $row) {
            foreach ($row['license']->assignments as $a) {
                $sector = $a->employee?->sector?->name ?? $a->asset?->employee?->sector?->name ?? 'Sem setor';
                $bySector[$sector] = ($bySector[$sector] ?? 0) + $row['perSeat'];
            }
        }
        $contractsMonthly = round($contracts->sum('monthly'), 2);
        if ($contractsMonthly > 0) {
            $bySector['Empresa toda (contratos)'] = $contractsMonthly;
        }
        $unused = round($licenses->sum('unused'), 2);
        if ($unused > 0) {
            $bySector['Vagas de licença sem uso'] = $unused;
        }

        $licensesMonthly = round($licenses->sum('monthly'), 2);
        $monthly = round($licensesMonthly + $contractsMonthly, 2);

        $byKind = $contracts->groupBy(fn ($r) => $r['contract']->kindLabel())->map->sum('monthly');
        if ($licensesMonthly > 0) {
            $byKind['Licenças de software'] = $licensesMonthly;
        }

        $year = now()->year;
        $bought = Asset::query()->whereYear('purchase_date', $year)->whereNotNull('purchase_value')->get();
        $oneOff = License::query()->where('billing', 'unico')->whereYear('purchased_at', $year)->whereNotNull('cost')->get();

        return [
            'monthly' => $monthly,
            'yearly' => round($monthly * 12, 2),
            'licensesMonthly' => $licensesMonthly,
            'contractsMonthly' => $contractsMonthly,
            'unusedMonthly' => $unused,
            'licenses' => $licenses->filter(fn ($r) => $r['monthly'] > 0)->sortByDesc('monthly')->values(),
            'contracts' => $contracts->sortByDesc('monthly')->values(),
            'bySector' => $bySector->map(fn ($v) => round($v, 2))->sortDesc(),
            'byKind' => $byKind->map(fn ($v) => round($v, 2))->sortDesc(),
            'purchases' => [
                'year' => $year,
                'total' => round((float) $bought->sum('purchase_value') + (float) $oneOff->sum('cost'), 2),
                'count' => $bought->count() + $oneOff->count(),
                'byType' => $bought->groupBy(fn (Asset $a) => $a->type->label())->map(fn ($g) => round((float) $g->sum('purchase_value'), 2))
                    ->when($oneOff->isNotEmpty(), fn ($c) => $c->put('Licenças (pagamento único)', round((float) $oneOff->sum('cost'), 2)))
                    ->sortDesc(),
            ],
            'assetValue' => round((float) Asset::query()->where('status', '!=', AssetStatus::Baixado)->sum('purchase_value'), 2),
            'upcoming' => self::upcoming($days),
        ];
    }

    /**
     * Vence/renova nos próximos dias (licenças e contratos), com o valor envolvido.
     *
     * @return Collection<int, array{date: Carbon, what: string, name: string, value: ?string, url: string}>
     */
    public static function upcoming(int $days): Collection
    {
        $limit = today()->addDays($days);
        $items = collect();

        foreach (License::whereNotNull('expires_at')->whereBetween('expires_at', [today(), $limit])->get() as $l) {
            $items->push([
                'date' => $l->expires_at, 'what' => 'Licença vence', 'name' => $l->name,
                'value' => $l->cost ? 'R$ '.number_format((float) $l->cost, 2, ',', '.').' '.(License::BILLING[$l->billing] ?? '') : null,
                'url' => route('licenses.show', $l),
            ]);
        }

        foreach (Contract::query()->whereNotNull('ends_at')->where('ends_at', '>=', today())->get() as $c) {
            $deadline = $c->noticeDeadline();
            [$date, $what] = $deadline && $deadline->gte(today())
                ? [$deadline, 'Último dia para cancelar (renova sozinho)']
                : [$c->ends_at, 'Contrato termina'];
            if ($date->lte($limit)) {
                $items->push([
                    'date' => $date, 'what' => $what, 'name' => $c->name.($c->supplier ? " — {$c->supplier}" : ''),
                    'value' => $c->monthly_value ? 'R$ '.number_format((float) $c->monthly_value, 2, ',', '.').' por mês' : null,
                    'url' => route('contracts.edit', $c),
                ]);
            }
        }

        return $items->sortBy('date')->values();
    }
}
