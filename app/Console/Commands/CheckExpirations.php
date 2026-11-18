<?php

namespace App\Console\Commands;

use App\Enums\Permission;
use App\Models\Asset;
use App\Models\Contract;
use App\Models\Domain;
use App\Models\License;
use App\Models\User;
use App\Notifications\ExpirationDigestNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * Avisa a TI, uma vez por dia, do que está vencendo: registro de domínio, certificado SSL,
 * garantia de ativos, licenças e contratos (fim e prazo para cancelar a renovação). Para não virar spam, cada item só entra no e-mail nos marcos de
 * 30, 15, 7 e 1 dia(s) antes e no próprio dia do vencimento.
 */
class CheckExpirations extends Command
{
    protected $signature = 'inventario:alertas-vencimento';

    protected $description = 'Envia à TI o resumo de domínios, certificados e garantias perto de vencer';

    /** Dias de antecedência em que o item é lembrado. */
    public const MILESTONES = [30, 15, 7, 1, 0];

    public function handle(): int
    {
        $items = $this->expiringItems();

        if ($items === []) {
            $this->info('Nada vencendo nos marcos de aviso hoje.');

            return self::SUCCESS;
        }

        // Quem cuida de domínios/certificados ou de ativos (garantias) recebe o resumo.
        $recipients = User::withAnyPermission([Permission::Infrastructure, Permission::Inventory])->get();
        Notification::send($recipients, new ExpirationDigestNotification($items));

        $this->info(count($items).' item(ns) avisado(s) para '.$recipients->count().' pessoa(s).');

        return self::SUCCESS;
    }

    /**
     * @return list<array{what: string, name: string, date: string, days: int, url: string}>
     */
    public function expiringItems(): array
    {
        $limit = today()->addDays(max(self::MILESTONES));
        $items = [];

        Domain::query()
            ->where(fn ($q) => $q->whereBetween('expires_at', [today(), $limit])
                ->orWhereBetween('ssl_expires_at', [today(), $limit]))
            ->orderBy('name')
            ->each(function (Domain $domain) use (&$items) {
                $url = route('domains.edit', $domain);
                $this->addIfMilestone($items, 'Registro do domínio', $domain->name, $domain->expires_at, $url);
                $this->addIfMilestone($items, 'Certificado SSL', $domain->name, $domain->ssl_expires_at, $url);
            });

        Asset::query()
            ->whereBetween('warranty_until', [today(), $limit])
            ->orderBy('tag')
            ->each(function (Asset $asset) use (&$items) {
                $this->addIfMilestone($items, 'Garantia', "{$asset->tag} — {$asset->name}", $asset->warranty_until, route('assets.show', $asset));
            });

        License::query()
            ->whereBetween('expires_at', [today(), $limit])
            ->orderBy('name')
            ->each(function (License $license) use (&$items) {
                $this->addIfMilestone($items, 'Licença', $license->name, $license->expires_at, route('licenses.show', $license));
            });

        // O prazo para cancelar pode estar até 365 dias antes do fim: filtra no PHP.
        Contract::query()
            ->where('ends_at', '>=', today())
            ->orderBy('name')
            ->each(function (Contract $contract) use (&$items) {
                $url = route('contracts.edit', $contract);
                $name = "{$contract->name} ({$contract->supplier})";
                $this->addIfMilestone($items, 'Prazo para cancelar a renovação', $name, $contract->noticeDeadline(), $url);
                $this->addIfMilestone($items, 'Fim do contrato', $name, $contract->ends_at, $url);
            });

        usort($items, fn ($a, $b) => $a['days'] <=> $b['days']);

        return $items;
    }

    /**
     * @param  list<array{what: string, name: string, date: string, days: int, url: string}>  $items
     */
    private function addIfMilestone(array &$items, string $what, string $name, ?Carbon $date, string $url): void
    {
        if ($date === null) {
            return;
        }

        $days = (int) today()->diffInDays($date->copy()->startOfDay(), false);

        if (in_array($days, self::MILESTONES, true)) {
            $items[] = ['what' => $what, 'name' => $name, 'date' => $date->format('d/m/Y'), 'days' => $days, 'url' => $url];
        }
    }
}
