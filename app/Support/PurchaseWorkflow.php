<?php

namespace App\Support;

use App\Enums\Permission;
use App\Models\PurchaseRequest;
use App\Models\SectorBudget;
use App\Models\User;
use App\Notifications\BudgetAlertNotification;
use App\Notifications\PurchaseRequestNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Regras compartilhadas das solicitações de compra: a decisão do diretor (pelo painel ou pelo
 * link do e-mail), os avisos e o controle do orçamento do setor.
 */
class PurchaseWorkflow
{
    /** Situações de quem já foi aprovado (contam no orçamento). */
    public const APPROVED = ['aprovada', 'em_cotacao', 'comprada', 'aguardando_entrega', 'entregue'];

    /**
     * Aprova, devolve para ajuste ou reprova. Retorna false se ela já não estava esperando decisão
     * (ex.: dois cliques, ou alguém decidiu antes pelo painel).
     */
    public static function decide(PurchaseRequest $purchase, User $user, string $decision, ?string $note, string $via = ''): bool
    {
        $done = DB::transaction(function () use ($purchase, $user, $decision, $note, $via) {
            $locked = PurchaseRequest::query()->lockForUpdate()->find($purchase->id);
            if (! $locked || ! $locked->canDecide($user)) {
                return false;
            }
            $tags = implode(', ', array_filter([$via, Delegation::note($user, $locked->approver)]));
            $locked->moveTo($decision, $user, trim(($note ?? '').($tags ? " ({$tags})" : '')) ?: null, ['decided_by' => $user->id, 'decided_at' => now()]);

            return true;
        });

        if (! $done) {
            return false;
        }

        $purchase->refresh();
        self::notify(collect([$purchase->requester]), $purchase, $decision, $note, $user);
        if ($decision === 'aprovada') {
            self::notify(User::withAnyPermission([Permission::Purchasing])->get(), $purchase, 'para_compras', $note, $user);
            self::checkBudget($purchase);
        }

        return true;
    }

    /** Avisa (sem repetir e sem avisar quem fez a ação). */
    public static function notify(Collection $users, PurchaseRequest $purchase, string $event, ?string $note, ?User $actor): void
    {
        $users = $users->filter(fn ($u) => $u instanceof User && $u->active && $u->id !== $actor?->id)->unique('id');
        if ($users->isNotEmpty()) {
            Notification::send($users, new PurchaseRequestNotification($purchase, $event, $note, $actor?->name));
        }
    }

    /**
     * Uso do orçamento do setor no ano: aprovado (valor final ou estimado), aguardando aprovação e %.
     *
     * @return array{budget: ?SectorBudget, amount: float, spent: float, pending: float, pct: ?float, remaining: ?float}
     */
    public static function budgetUsage(?int $sectorId, int $year): array
    {
        $budget = $sectorId ? SectorBudget::where('sector_id', $sectorId)->where('year', $year)->first() : null;
        $base = fn () => PurchaseRequest::query()->where('sector_id', $sectorId);

        $spent = $sectorId ? (float) $base()->whereIn('status', self::APPROVED)->whereYear('decided_at', $year)
            ->sum(DB::raw('COALESCE(final_total, estimated_total)')) : 0.0;
        $pending = $sectorId ? (float) $base()->whereIn('status', ['aguardando_aprovacao', 'ajuste'])->sum('estimated_total') : 0.0;
        $amount = (float) ($budget?->amount ?? 0);

        return [
            'budget' => $budget,
            'amount' => $amount,
            'spent' => round($spent, 2),
            'pending' => round($pending, 2),
            'pct' => $amount > 0 ? round($spent / $amount * 100, 1) : null,
            'remaining' => $budget ? round($amount - $spent, 2) : null,
        ];
    }

    /** Depois de uma aprovação: avisa a diretoria (e o diretor do setor) ao passar de 80% e de 100%. */
    public static function checkBudget(PurchaseRequest $purchase): void
    {
        $year = ($purchase->decided_at ?? now())->year;
        $usage = self::budgetUsage($purchase->sector_id, $year);
        $budget = $usage['budget'];
        if (! $budget || $usage['pct'] === null) {
            return;
        }

        $level = match (true) {
            $usage['pct'] >= 100 && ! $budget->alerted_100_at => 100,
            $usage['pct'] >= 80 && $usage['pct'] < 100 && ! $budget->alerted_80_at => 80,
            default => null,
        };
        if ($level === null) {
            return;
        }

        $budget->forceFill($level === 100 ? ['alerted_100_at' => now(), 'alerted_80_at' => $budget->alerted_80_at ?? now()] : ['alerted_80_at' => now()])->save();

        $to = User::withAnyPermission([Permission::Executive])->get();
        if ($purchase->sector?->purchaseApprover) {
            $to->push($purchase->sector->purchaseApprover);
        }
        $to = $to->filter(fn (User $u) => $u->active)->unique('id');
        if ($to->isNotEmpty()) {
            Notification::send($to, new BudgetAlertNotification($purchase->sector->name, $year, $usage['pct'], $usage['spent'], $usage['amount'], $purchase));
        }
    }
}
