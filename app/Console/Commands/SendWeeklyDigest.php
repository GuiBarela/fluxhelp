<?php

namespace App\Console\Commands;

use App\Enums\Permission;
use App\Models\ActionItem;
use App\Models\Goal;
use App\Models\Project;
use App\Models\PurchaseRequest;
use App\Models\Sector;
use App\Models\SectorBudget;
use App\Models\SectorRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\WeeklyDigestNotification;
use App\Support\PurchaseWorkflow;
use App\Support\SectorSummary;
use Illuminate\Console\Command;

/** Toda segunda: cada gestor recebe as pendências do(s) setor(es); a diretoria, o resumo da empresa. */
class SendWeeklyDigest extends Command
{
    protected $signature = 'gestao:resumo-semanal {--para= : só para este e-mail (teste)}';

    protected $description = 'Resumo semanal das pendências para gestores e diretoria';

    public function handle(): int
    {
        $only = $this->option('para');
        $sent = 0;

        // Gestores: um e-mail com uma seção por setor que gerenciam.
        $sectors = Sector::whereNotNull('manager_id')->with('manager')->orderBy('name')->get()->filter(fn ($s) => $s->manager?->active);
        foreach ($sectors->groupBy('manager_id') as $managed) {
            $manager = $managed->first()->manager;
            if ($only && $manager->email !== $only) {
                continue;
            }
            $sections = $managed->mapWithKeys(fn (Sector $s) => [$s->name => SectorSummary::attention(SectorSummary::build($s, $manager))])->all();
            $manager->notify(new WeeklyDigestNotification($sections, 'gestor'));
            $sent++;
        }

        // Diretoria: visão da empresa.
        $company = $this->company();
        foreach (User::withAnyPermission([Permission::Executive])->get() as $director) {
            if ($only && $director->email !== $only) {
                continue;
            }
            $director->notify(new WeeklyDigestNotification(['Empresa' => $company], 'diretoria'));
            $sent++;
        }

        $this->info("Resumos enviados: {$sent}.");

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function company(): array
    {
        $lines = [];
        $open = PurchaseRequest::open()->with('sector:id,name')->get();
        if ($stalled = $open->filter->isStalled()) {
            if ($stalled->isNotEmpty()) {
                $lines[] = $stalled->count().' compra(s) parada(s): '.$stalled->groupBy(fn ($p) => PurchaseRequest::STAGES[$p->stage()][0])->map->count()->map(fn ($n, $k) => "{$k} {$n}")->join(', ');
            }
        }
        $budgets = SectorBudget::with('sector:id,name')->where('year', now()->year)->get()
            ->map(fn ($b) => ['name' => $b->sector->name] + PurchaseWorkflow::budgetUsage($b->sector_id, now()->year))->filter(fn ($b) => $b['pct'] >= 80);
        if ($budgets->isNotEmpty()) {
            $lines[] = 'Orçamento de compras: '.$budgets->map(fn ($b) => $b['name'].' '.number_format($b['pct'], 0, ',', '.').'%')->join(', ');
        }
        if ($late = ActionItem::overdue()->count()) {
            $lines[] = "{$late} tarefa(s) de reunião atrasada(s)";
        }
        $lastMonth = now()->subMonthNoOverflow()->startOfMonth();
        $below = Goal::active()->with('values')->get()->filter(fn (Goal $g) => $g->situationFor($lastMonth) === 'abaixo');
        if ($below->isNotEmpty()) {
            $lines[] = 'Metas abaixo em '.$lastMonth->translatedFormat('F').': '.$below->pluck('name')->join(', ');
        }
        $risky = Project::open()->with('milestones')->get()->filter(fn (Project $p) => $p->effectiveHealth() !== 'verde');
        if ($risky->isNotEmpty()) {
            $lines[] = 'Projetos em atenção/risco: '.$risky->pluck('name')->join(', ');
        }
        $requests = SectorRequest::active()->whereNotNull('due_at')->where('due_at', '<', now())->with('sector:id,name')->get();
        if ($requests->isNotEmpty()) {
            $lines[] = 'Pedidos aos setores atrasados: '.$requests->groupBy('sector.name')->map->count()->map(fn ($n, $k) => "{$k} {$n}")->join(', ');
        }
        $fleet = Vehicle::where('status', '!=', 'inativo')->get()->flatMap(fn ($v) => array_map(fn ($i) => "{$v->plate} {$i['what']}", $v->dueItems(15)));
        if ($fleet->isNotEmpty()) {
            $lines[] = 'Frota (15 dias): '.$fleet->join(', ');
        }

        return $lines;
    }
}
