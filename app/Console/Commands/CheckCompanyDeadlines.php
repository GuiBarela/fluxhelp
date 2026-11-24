<?php

namespace App\Console\Commands;

use App\Enums\Permission;
use App\Models\CompanyDeadline;
use App\Models\User;
use App\Notifications\CompanyDeadlineNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Todo dia: avisa os vencimentos da empresa (aluguel, seguro, alvará...) para o responsável de cada item
 * e para quem tem a rotina "Vencimentos da empresa". Para não virar spam, cada item só entra:
 *  - no 1º dia do prazo de aviso, a 30, 15, 7 e 1 dia(s) e no dia do vencimento;
 *  - depois de vencido, uma vez por semana (até 8 semanas) enquanto não for renovado ou encerrado.
 */
class CheckCompanyDeadlines extends Command
{
    protected $signature = 'empresa:alertas-vencimento';

    protected $description = 'Avisa o responsável e a gestão dos vencimentos da empresa perto de vencer ou vencidos';

    public const MILESTONES = [30, 15, 7, 1, 0];

    public function handle(): int
    {
        $due = $this->dueToday();

        if ($due->isEmpty()) {
            $this->info('Nenhum vencimento da empresa para avisar hoje.');

            return self::SUCCESS;
        }

        $managers = User::withAnyPermission([Permission::Deadlines])->where('active', true)->get();
        $recipients = 0;

        // Quem cuida dos vencimentos recebe tudo; o responsável recebe só os itens dele.
        $perUser = [];
        foreach ($managers as $user) {
            $perUser[$user->id] = [$user, $due];
        }
        foreach ($due->groupBy('responsible_id') as $userId => $items) {
            $user = $items->first()->responsible;
            if ($userId && $user?->active && ! isset($perUser[$userId])) {
                $perUser[$userId] = [$user, $items];
            }
        }

        foreach ($perUser as [$user, $items]) {
            $user->notify(new CompanyDeadlineNotification($items->values()));
            $recipients++;
        }

        $this->info("{$due->count()} vencimento(s) avisado(s) para {$recipients} pessoa(s).");

        return self::SUCCESS;
    }

    /** @return Collection<int, CompanyDeadline> */
    public function dueToday(): Collection
    {
        return CompanyDeadline::active()->with('responsible')->orderBy('expires_at')->get()
            ->filter(function (CompanyDeadline $d) {
                $days = $d->daysLeft();

                if ($days < 0) {
                    return $days >= -56 && $days % 7 === 0;
                }

                return $days === $d->notice_days || ($days <= $d->notice_days && in_array($days, self::MILESTONES, true));
            })
            ->values();
    }
}
