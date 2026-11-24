<?php

namespace App\Support;

use App\Models\AccessReview;
use App\Models\ActionItem;
use App\Models\Announcement;
use App\Models\CompanyDeadline;
use App\Models\ExpenseClaim;
use App\Models\Goal;
use App\Models\Meeting;
use App\Models\Monitor;
use App\Models\OneOnOne;
use App\Models\Policy;
use App\Models\Project;
use App\Models\PurchaseRequest;
use App\Models\RequestType;
use App\Models\Sector;
use App\Models\SectorRequest;
use App\Models\SupplyItem;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Itens do menu lateral, por seção, já filtrados pelo que a pessoa pode ver
 * (cada item só aparece para quem tem a rotina liberada no setor: Admin → Setores).
 * Usado pelo menu e pela busca geral (Ctrl+K), para os dois nunca divergirem.
 */
class NavigationMenu
{
    /**
     * Cada item: [rótulo, rota, padrão de rota ativa, ícone, contador (0 = sem), contador é alerta (vermelho)?]
     *
     * @param  bool  $withCounts  false = sem as consultas dos contadores (a busca não precisa delas)
     * @return array<string, list<array{0: string, 1: string, 2: string|list<string>, 3: string, 4: int, 5: bool}>>
     */
    public static function sections(User $u, bool $withCounts = true): array
    {
        $can = fn (string $ability) => Gate::forUser($u)->allows($ability);
        $count = fn (callable $query) => $withCounts ? (int) $query() : 0;

        $pendingApprovals = Ticket::awaitingApprovalBy($u)->count();
        $isManager = Sector::where('manager_id', $u->id)->exists();

        // Vencimentos da empresa: quem cuida vê todos; o responsável por algum item também vê o menu.
        $deadlines = fn () => $can('vencimentos') ? CompanyDeadline::query() : CompanyDeadline::where('responsible_id', $u->id);
        $seesDeadlines = $can('vencimentos') || $deadlines()->exists();

        // Reuniões: quem registra, quem participou ou quem tem tarefa.
        $seesMeetings = $can('reunioes') || ActionItem::where('responsible_id', $u->id)->exists()
            || Meeting::whereHas('participants', fn ($q) => $q->whereKey($u->id))->exists();

        // Pedidos aos setores: quem é de um setor que recebe pedidos atende a fila dele.
        $attendsQueue = $u->sector_id && RequestType::where('sector_id', $u->sector_id)->exists();

        // Estoques: quem cuida de todos ou quem é de um setor que tem estoque.
        $seesSupplies = $can('estoques') || ($u->sector_id && SupplyItem::where('sector_id', $u->sector_id)->exists());

        // Caixa única de aprovações: catálogo + compras + reembolsos (inclui o que é do titular que a pessoa substitui).
        $approvalsCount = $pendingApprovals + PurchaseRequest::awaitingDecisionBy($u)->count() + ExpenseClaim::awaitingDecisionBy($u)->count();
        $approves = $approvalsCount > 0 || $u->isAdmin() || $isManager || $can('compras.aprovar')
            || Sector::where('purchase_approver_id', $u->id)->exists();

        // [rótulo, rota, padrão, visível?, ícone, contador, alerta?]
        $sections = [
            '' => [
                ['Painel', 'dashboard', 'dashboard', true, 'home', 0, false],
                ['Aprovações', 'approvals.index', 'approvals.*', $approves, 'check', $withCounts ? $approvalsCount : 0, false],
                ['Meu setor', 'my-sector', 'my-sector', $isManager || $can('diretoria'), 'squares', 0, false],
                ['Notificações', 'notifications.index', 'notifications.*', true, 'bell', $count(fn () => $u->unreadNotifications()->count()), false],
            ],
            'Pedir' => [
                ['Chamados de TI', 'tickets.index', ['tickets.index', 'tickets.show', 'service-requests.*'], true, 'inbox', 0, false],
                ['Pedidos aos setores', 'sector-requests.index', 'sector-requests.*', true, 'inbox-stack', $count(fn () => SectorRequest::active()->where('requester_id', $u->id)->where('status', 'aguardando')->count()
                    + ($attendsQueue ? SectorRequest::active()->where('sector_id', $u->sector_id)->whereNull('assignee_id')->count() : 0)), false],
                ['Compras', 'purchases.index', 'purchases.*', true, 'cart', $can('compras') ? $count(fn () => PurchaseRequest::where('status', 'aprovada')->count()) : 0, false],
                ['Reembolsos', 'expenses.index', 'expenses.*', true, 'receipt', $can('reembolsos') ? $count(fn () => ExpenseClaim::where('status', 'aprovado')->count()) : 0, false],
            ],
            'Empresa' => [
                ['Comunicados', 'announcements.index', 'announcements.*', true, 'megaphone', $count(fn () => Announcement::unreadBy($u)->count()), true],
                ['Políticas e documentos', 'policies.index', 'policies.*', true, 'document-check', $count(fn () => Policy::pendingFor($u)->count()), true],
                ['Funcionários e ramais', 'employees.index', 'employees.*', $can('funcionarios.ver'), 'users', 0, false],
                ['Férias e ausências', 'absences.index', 'absences.*', $can('funcionarios.ver') || $can('diretoria'), 'sun', 0, false],
                ['Salas', 'rooms.index', 'rooms.*', $can('salas.reservar'), 'calendar', 0, false],
                ['Reuniões e tarefas', 'meetings.index', 'meetings.*', $seesMeetings, 'clipboard', $seesMeetings ? $count(fn () => ActionItem::pending()->where('responsible_id', $u->id)->count()) : 0, false],
                ['Conversas 1:1', 'one-on-ones.index', 'one-on-ones.*', $can('diretoria') || OneOnOne::hasTeam($u), 'chat', 0, false],
            ],
            'Operação' => [
                ['Estoques', 'supplies.index', 'supplies.*', $seesSupplies, 'archive', $seesSupplies ? $count(fn () => SupplyItem::manageableBy($u)->active()->low()->count()) : 0, true],
                ['Patrimônio', 'patrimony.index', 'patrimony.*', $can('patrimonio') || $can('diretoria'), 'building', 0, false],
                ['Frota', 'vehicles.index', 'vehicles.*', $can('frota') || $can('diretoria'), 'truck', 0, false],
                ['Fornecedores', 'suppliers.index', 'suppliers.*', PurchaseRequest::seesAll($u), 'briefcase', 0, false],
            ],
            'Atendimento' => [
                ['Painel de SLA', 'sla.index', 'sla.*', $u->isStaff() || $can('relatorios'), 'clock', $count(fn () => $u->isStaff() ? Ticket::overdue()->count() : 0), true],
                ['Respostas prontas', 'canned.index', 'canned.*', $can('chamados.atender'), 'chat', 0, false],
                ['Chamados recorrentes', 'recurring-tickets.index', 'recurring-tickets.*', $can('chamados.atender'), 'repeat', 0, false],
                ['Base de conhecimento', 'knowledge.index', 'knowledge.*', $can('chamados.atender'), 'book', 0, false],
                ['Avisos de status', 'notices.index', 'notices.*', $can('chamados.atender'), 'megaphone', 0, false],
            ],
            'TI' => [
                ['Problemas', 'problems.index', 'problems.*', $can('chamados.atender'), 'bug', 0, false],
                ['Mudanças planejadas', 'changes.index', 'changes.*', $can('chamados.atender'), 'wrench', 0, false],
                ['Mapa de serviços', 'services.index', 'services.*', $can('chamados.atender'), 'squares', 0, false],
                ['Monitoramento', 'monitors.index', 'monitors.*', $can('infraestrutura'), 'signal', $count(fn () => Monitor::active()->where('status', 'fora')->count()), true],
                ['Inventário e ativos', 'inventory', ['assets.*', 'stock.*', 'licenses.*', 'contracts.*', 'infra.*', 'servers.*', 'domains.*'], $can('inventario') || $can('infraestrutura'), 'computer', 0, false],
                ['Celulares', 'phones.index', 'phones.*', $can('celulares'), 'phone', 0, false],
                ['Linhas telefônicas', 'phone-lines.index', 'phone-lines.*', $can('linhas'), 'signal', 0, false],
            ],
            'Gestão' => [
                ['Painel da diretoria', 'executive.index', 'executive.*', $can('diretoria'), 'presentation', 0, false],
                ['Projetos', 'projects.index', 'projects.*', $can('projetos') || $can('diretoria') || Project::visibleTo($u)->exists(), 'flag', 0, false],
                ['Metas por setor', 'goals.index', 'goals.*', $can('diretoria') || Goal::where('responsible_id', $u->id)->exists(), 'target', 0, false],
                ['Orçamento por setor', 'budgets.index', 'budgets.*', $can('diretoria'), 'money', 0, false],
                ['Vencimentos da empresa', 'deadlines.index', 'deadlines.*', $seesDeadlines, 'document', $seesDeadlines ? $count(fn () => $deadlines()->active()->where('expires_at', '<', today())->count()) : 0, true],
                ['Admissões e desligamentos', 'employee-processes.index', 'employee-processes.*', $u->isStaff() || $can('funcionarios.editar'), 'user-plus', 0, false],
                ['Revisão de acessos', 'access-reviews.index', 'access-reviews.*', $u->isAdmin() || AccessReview::assignedTo($u)->exists(), 'shield', $count(fn () => AccessReview::pending()->assignedTo($u)->count()), false],
                ['Relatório de atendimento', 'admin.reports.index', 'admin.reports.*', $can('relatorios'), 'chart', 0, false],
                ['Custos de TI', 'admin.costs.index', 'admin.costs.*', $can('relatorios'), 'money', 0, false],
            ],
            'Configurações' => [
                ['Atendimento e prazos', 'admin.service-settings.index', 'admin.service-settings.*', $can('atendimento.configurar'), 'cog', 0, false],
                ['Catálogo de serviços', 'admin.service-items.index', 'admin.service-items.*', $can('atendimento.configurar'), 'catalog', 0, false],
                ['Categorias de chamado', 'admin.categories.index', 'admin.categories.*', $can('chamados.categorias'), 'tag', 0, false],
                ['Cadastro de salas', 'admin.rooms.index', 'admin.rooms.*', $can('salas.cadastrar'), 'building', 0, false],
                ['Usuários do sistema', 'admin.users.index', 'admin.users.*', $u->isAdmin(), 'user-group', 0, false],
                ['Setores e permissões', 'admin.sectors.index', 'admin.sectors.*', $u->isAdmin(), 'key', 0, false],
                ['Marca', 'admin.branding.index', 'admin.branding.*', $u->isAdmin(), 'sun', 0, false],
                ['E-mail', 'admin.email-settings.index', 'admin.email-settings.*', $u->isAdmin(), 'inbox', 0, false],
                ['Auditoria', 'admin.audit.index', 'admin.audit.*', $u->isSuperAdmin(), 'audit', 0, false],
            ],
        ];

        // Só os itens liberados (sem a coluna "visível?"); seção vazia some.
        return array_filter(array_map(
            fn ($items) => array_values(array_map(
                fn ($i) => [$i[0], $i[1], $i[2], $i[4], $i[5], $i[6]],
                array_filter($items, fn ($i) => $i[3]),
            )),
            $sections,
        ));
    }
}
