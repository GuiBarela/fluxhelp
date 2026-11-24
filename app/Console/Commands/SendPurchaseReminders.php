<?php

namespace App\Console\Commands;

use App\Enums\Permission;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Notifications\PurchaseReminderNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Lembretes de compras paradas.
 *  - padrão (dias úteis): cada diretor recebe as solicitações esperando a decisão dele há 2+ dias;
 *  - --semanal (segundas): Compras recebe as paradas com ela (5+ dias) e as entregas atrasadas;
 *    quem pediu recebe as que voltaram para ajuste e estão paradas (5+ dias).
 */
class SendPurchaseReminders extends Command
{
    protected $signature = 'compras:lembretes {--semanal : resumo semanal para Compras e para quem precisa ajustar}';

    protected $description = 'Avisa quem está com solicitações de compra paradas';

    public function handle(): int
    {
        $sent = $this->option('semanal') ? $this->weekly() : $this->approvals();
        $this->info("Lembretes enviados: {$sent}.");

        return self::SUCCESS;
    }

    /** Diretor: o que espera a decisão dele há 2 dias ou mais. */
    private function approvals(): int
    {
        $limit = PurchaseRequest::STAGES['diretoria'][1];
        $pending = PurchaseRequest::with(['approver', 'requester:id,name', 'sector:id,name'])
            ->where('status', 'aguardando_aprovacao')
            ->where('status_since', '<=', now()->subDays($limit))
            ->orderBy('status_since')->get();

        $byUser = [];
        foreach ($pending as $p) {
            foreach ($p->approvers() as $u) {
                $byUser[$u->id] ??= ['user' => $u, 'items' => collect()];
                $byUser[$u->id]['items']->push($p);
            }
        }

        foreach ($byUser as ['user' => $user, 'items' => $items]) {
            $user->notify(new PurchaseReminderNotification($items, 'aprovar'));
        }

        return count($byUser);
    }

    private function weekly(): int
    {
        $sent = 0;

        // Compras: paradas com ela e entregas com a previsão vencida
        $buying = PurchaseRequest::with(['requester:id,name', 'sector:id,name', 'purchaser:id,name'])->open()->get()
            ->filter(fn (PurchaseRequest $p) => in_array($p->stage(), ['compras', 'entrega'], true) && $p->isStalled())
            ->sortBy('status_since')->values();
        if ($buying->isNotEmpty()) {
            $buyers = User::withAnyPermission([Permission::Purchasing])->get();
            foreach ($buyers as $buyer) {
                $buyer->notify(new PurchaseReminderNotification($buying, 'compras'));
                $sent++;
            }
        }

        // Quem pediu: devolvidas para ajuste e esquecidas
        PurchaseRequest::with('requester')->where('status', 'ajuste')
            ->where('status_since', '<=', now()->subDays(PurchaseRequest::STAGES['solicitante'][1]))
            ->get()
            ->groupBy('requester_id')
            ->each(function (Collection $items) use (&$sent) {
                $requester = $items->first()->requester;
                if ($requester?->active) {
                    $requester->notify(new PurchaseReminderNotification($items, 'ajuste'));
                    $sent++;
                }
            });

        return $sent;
    }
}
