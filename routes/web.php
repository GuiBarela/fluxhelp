<?php

use App\Http\Controllers\AbsenceController;
use App\Http\Controllers\AccessReviewController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CannedReplyController;
use App\Http\Controllers\ChangeRequestController;
use App\Http\Controllers\CompanyAssetController;
use App\Http\Controllers\CompanyDeadlineController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeImportController;
use App\Http\Controllers\EmployeeProcessController;
use App\Http\Controllers\ExecutiveDashboardController;
use App\Http\Controllers\ExpenseClaimController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\GoalController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\Inventory\AssetController;
use App\Http\Controllers\Inventory\ContractController;
use App\Http\Controllers\Inventory\InfraController;
use App\Http\Controllers\Inventory\LicenseController;
use App\Http\Controllers\Inventory\StockItemController;
use App\Http\Controllers\ItServiceController;
use App\Http\Controllers\KnowledgeArticleController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\MonitorController;
use App\Http\Controllers\MySectorController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OneOnOneController;
use App\Http\Controllers\PhoneController;
use App\Http\Controllers\PhoneLineController;
use App\Http\Controllers\PolicyController;
use App\Http\Controllers\ProblemController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\PurchaseEmailDecisionController;
use App\Http\Controllers\PurchaseRequestController;
use App\Http\Controllers\RecurringTicketController;
use App\Http\Controllers\SectorBudgetController;
use App\Http\Controllers\SectorRequestController;
use App\Http\Controllers\ServiceRequestController;
use App\Http\Controllers\SlaBoardController;
use App\Http\Controllers\StatusNoticeController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupplyController;
use App\Http\Controllers\TicketBulkController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TicketMergeController;
use App\Http\Controllers\TicketRatingController;
use App\Http\Controllers\TicketReplyController;
use App\Http\Controllers\TicketTimeEntryController;
use App\Http\Controllers\TicketWatcherController;
use App\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/painel');

// Monitor de disponibilidade (sem login): banco, agendador e fila.
Route::get('/saude', HealthController::class)->name('health');

// Avaliação pelo link do e-mail: não exige login (o link é assinado e vale 15 dias).
Route::middleware(['signed', 'throttle:30,1'])->group(function () {
    Route::get('/avaliar/{ticket}/{nota}', [TicketRatingController::class, 'show'])->whereNumber('nota')->name('ratings.show');
    Route::post('/avaliar/{ticket}', [TicketRatingController::class, 'store'])->name('ratings.store');

    // Compra: o diretor decide pelo link do e-mail (vale 7 dias e só para ele; abrir não decide nada).
    Route::get('/compras/{purchase}/decidir/{user}', [PurchaseEmailDecisionController::class, 'show'])->name('purchases.email-decision');
    Route::post('/compras/{purchase}/decidir/{user}', [PurchaseEmailDecisionController::class, 'store'])->name('purchases.email-decide');
});

Route::middleware('auth')->group(function () {
    Route::get('/painel', DashboardController::class)->name('dashboard');

    // ---- Notificações (sininho) ----------------------------------------------
    Route::get('/notificacoes', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notificacoes/lidas', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notificacoes/{id}', [NotificationController::class, 'open'])->whereUuid('id')->name('notifications.open');

    // ---- Chamados --------------------------------------------------------
    Route::get('/chamados', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('/chamados/novo', [TicketController::class, 'create'])->middleware('can:chamados.abrir')->name('tickets.create');
    Route::get('/chamados/exportar/{format}', [TicketController::class, 'export'])->name('tickets.export');
    Route::post('/chamados/lote', TicketBulkController::class)->name('tickets.bulk');
    Route::post('/chamados/filas', [TicketController::class, 'saveView'])->name('tickets.views.store');
    Route::delete('/chamados/filas/{view}', [TicketController::class, 'destroyView'])->name('tickets.views.destroy');
    Route::post('/chamados', [TicketController::class, 'store'])->middleware('can:chamados.abrir')->name('tickets.store');
    Route::get('/chamados/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
    Route::patch('/chamados/{ticket}', [TicketController::class, 'update'])->name('tickets.update');
    Route::post('/chamados/{ticket}/assumir', [TicketController::class, 'assign'])->name('tickets.assign');
    Route::post('/chamados/{ticket}/fechar', [TicketController::class, 'close'])->name('tickets.close');
    Route::post('/chamados/{ticket}/respostas', [TicketReplyController::class, 'store'])->name('tickets.replies.store');
    Route::middleware('can:chamados.abrir')->group(function () {
        Route::get('/chamados/servicos/{item}', [ServiceRequestController::class, 'create'])->name('service-requests.create');
        Route::post('/chamados/servicos/{item}', [ServiceRequestController::class, 'store'])->name('service-requests.store');
    });
    Route::get('/aprovacoes', [ApprovalController::class, 'index'])->name('approvals.index');
    Route::post('/aprovacoes/substituto', [ApprovalController::class, 'storeDelegation'])->name('approvals.delegations.store');
    Route::delete('/aprovacoes/substituto/{delegation}', [ApprovalController::class, 'destroyDelegation'])->name('approvals.delegations.destroy');
    Route::post('/aprovacoes/{ticket}', [ApprovalController::class, 'decide'])->whereNumber('ticket')->name('approvals.decide');
    Route::post('/chamados/{ticket}/acompanhantes', [TicketWatcherController::class, 'store'])->name('tickets.watchers.store');
    Route::delete('/chamados/{ticket}/acompanhantes/{user}', [TicketWatcherController::class, 'destroy'])->name('tickets.watchers.destroy');
    Route::post('/chamados/{ticket}/horas', [TicketTimeEntryController::class, 'store'])->name('tickets.time.store');
    Route::delete('/chamados/{ticket}/horas/{timeEntry}', [TicketTimeEntryController::class, 'destroy'])->scopeBindings()->name('tickets.time.destroy');
    Route::get('/chamados/{ticket}/anexos/{attachment}', [AttachmentController::class, 'download'])
        ->scopeBindings()
        ->name('attachments.download');

    Route::post('/chamados/{ticket}/mesclar', [TicketMergeController::class, 'store'])->name('tickets.merge');

    // ---- Gestão de TI (ITSM): painel de SLA, problemas, mudanças e avisos ----
    Route::get('/sla', SlaBoardController::class)->name('sla.index'); // equipe ou quem vê relatórios (confere no controller)

    Route::middleware('can:chamados.atender')->group(function () {
        Route::resource('problemas', ProblemController::class)
            ->except('destroy')->parameters(['problemas' => 'problem'])->names('problems');
        Route::post('/problemas/{problem}/chamados', [ProblemController::class, 'attachTicket'])->name('problems.tickets.attach');
        Route::delete('/problemas/{problem}/chamados/{ticket}', [ProblemController::class, 'detachTicket'])->name('problems.tickets.detach');

        Route::resource('mudancas', ChangeRequestController::class)
            ->except('destroy')->parameters(['mudancas' => 'change'])->names('changes');
        Route::post('/mudancas/{change}/status', [ChangeRequestController::class, 'transition'])->name('changes.transition');
        Route::post('/mudancas/{change}/aviso', [ChangeRequestController::class, 'announce'])->name('changes.announce');

        Route::resource('avisos', StatusNoticeController::class)
            ->except('show')->parameters(['avisos' => 'notice'])->names('notices');
        Route::post('/avisos/{notice}/encerrar', [StatusNoticeController::class, 'resolve'])->name('notices.resolve');
    });

    // ---- Base de conhecimento (todos leem; a equipe escreve) ----------------
    Route::get('/conhecimento', [KnowledgeArticleController::class, 'index'])->name('knowledge.index');
    Route::get('/conhecimento/sugestoes', [KnowledgeArticleController::class, 'suggestions'])->name('knowledge.suggestions');
    Route::middleware('can:chamados.atender')->group(function () {
        Route::get('/conhecimento/novo', [KnowledgeArticleController::class, 'create'])->name('knowledge.create');
        Route::post('/conhecimento', [KnowledgeArticleController::class, 'store'])->name('knowledge.store');
        Route::get('/conhecimento/{article}/editar', [KnowledgeArticleController::class, 'edit'])->name('knowledge.edit');
        Route::put('/conhecimento/{article}', [KnowledgeArticleController::class, 'update'])->name('knowledge.update');
        Route::delete('/conhecimento/{article}', [KnowledgeArticleController::class, 'destroy'])->name('knowledge.destroy');
    });
    Route::get('/conhecimento/{article}', [KnowledgeArticleController::class, 'show'])->name('knowledge.show');
    Route::post('/conhecimento/{article}/resolveu', [KnowledgeArticleController::class, 'helpful'])->name('knowledge.helpful');

    // ---- Admissões e desligamentos (RH e TI; conferido no controller) ------
    Route::prefix('admissoes-desligamentos')->name('employee-processes.')->group(function () {
        Route::get('/', [EmployeeProcessController::class, 'index'])->name('index');
        Route::get('/novo', [EmployeeProcessController::class, 'create'])->name('create');
        Route::post('/', [EmployeeProcessController::class, 'store'])->name('store');
        Route::get('/{process}', [EmployeeProcessController::class, 'show'])->name('show');
        Route::post('/{process}/itens', [EmployeeProcessController::class, 'addItem'])->name('items.store');
        Route::post('/{process}/itens/{item}', [EmployeeProcessController::class, 'toggle'])->name('items.toggle');
        Route::post('/{process}/cancelar', [EmployeeProcessController::class, 'cancel'])->name('cancel');
        Route::post('/{process}/anonimizar', [EmployeeProcessController::class, 'anonymize'])->name('anonymize');
    });

    // ---- Mapa de serviços e monitoramento -----------------------------------
    Route::resource('servicos', ItServiceController::class)
        ->parameters(['servicos' => 'service'])->names('services')->middleware('can:chamados.atender');
    Route::middleware('can:infraestrutura')->group(function () {
        Route::resource('monitoramento', MonitorController::class)
            ->except('show')->parameters(['monitoramento' => 'monitor'])->names('monitors');
        Route::post('/monitoramento/{monitor}/testar', [MonitorController::class, 'test'])->name('monitors.test');
    });

    // ---- Revisão de acessos (gestores e administradores; conferido no controller) ----
    Route::get('/revisao-acessos', [AccessReviewController::class, 'index'])->name('access-reviews.index');
    Route::post('/revisao-acessos/iniciar', [AccessReviewController::class, 'start'])->name('access-reviews.start');
    Route::get('/revisao-acessos/{review}', [AccessReviewController::class, 'show'])->name('access-reviews.show');
    Route::post('/revisao-acessos/{review}', [AccessReviewController::class, 'complete'])->name('access-reviews.complete');

    // ---- Respostas prontas (equipe de TI) --------------------------------
    Route::middleware('can:chamados.atender')->prefix('respostas-prontas')->name('canned.')->group(function () {
        Route::get('/', [CannedReplyController::class, 'index'])->name('index');
        Route::post('/', [CannedReplyController::class, 'store'])->name('store');
        Route::put('/{reply}', [CannedReplyController::class, 'update'])->name('update');
        Route::delete('/{reply}', [CannedReplyController::class, 'destroy'])->name('destroy');
    });

    // ---- Chamados recorrentes (equipe de TI) -------------------------------
    Route::resource('chamados-recorrentes', RecurringTicketController::class)
        ->except('show')
        ->parameters(['chamados-recorrentes' => 'recurringTicket'])
        ->names('recurring-tickets')
        ->middleware('can:chamados.atender');

    // ---- Salas ------------------------------------------------------------
    Route::middleware('can:salas.reservar')->group(function () {
        Route::get('/salas', [BookingController::class, 'index'])->name('rooms.index');
        Route::post('/salas/reservas', [BookingController::class, 'store'])->name('bookings.store');
        Route::delete('/salas/reservas/{booking}', [BookingController::class, 'destroy'])->name('bookings.destroy');
    });

    // ---- Funcionários -----------------------------------------------------
    Route::middleware('can:funcionarios.ver')->group(function () {
        Route::get('/funcionarios', [EmployeeController::class, 'index'])->name('employees.index');
        Route::get('/funcionarios/exportar/{format}', [EmployeeController::class, 'export'])->name('employees.export');
        Route::get('/funcionarios/ramais', [EmployeeController::class, 'extensions'])->name('employees.extensions');
        Route::get('/funcionarios/organograma', [EmployeeController::class, 'orgChart'])->name('employees.org-chart');
    });
    // Importar o diretório por planilha: só administradores.
    Route::middleware('role:admin')->prefix('funcionarios/importar')->name('employees.import')->group(function () {
        Route::get('/', [EmployeeImportController::class, 'create']);
        Route::post('/', [EmployeeImportController::class, 'store'])->name('.store');
        Route::get('/modelo/{format}', [EmployeeImportController::class, 'template'])->name('.template');
    });
    Route::middleware('can:funcionarios.editar')->group(function () {
        Route::get('/funcionarios/novo', [EmployeeController::class, 'create'])->name('employees.create');
        Route::post('/funcionarios', [EmployeeController::class, 'store'])->name('employees.store');
        Route::get('/funcionarios/{employee}/editar', [EmployeeController::class, 'edit'])->name('employees.edit');
        Route::put('/funcionarios/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
    });

    // ---- Inventário (só TI) ---------------------------------------------
    // Entrada do menu "Inventário": vai para a primeira aba que a pessoa pode ver.
    Route::get('/inventario', function () {
        $user = request()->user();
        abort_unless($user->can('inventario') || $user->can('infraestrutura'), 403);

        return redirect()->route($user->can('inventario') ? 'assets.index' : 'infra.index');
    })->name('inventory');

    Route::middleware('can:inventario')->prefix('inventario')->group(function () {
        Route::get('/ativos/exportar/{format}', [AssetController::class, 'export'])->name('assets.export');
        Route::get('/estoque/exportar/{format}', [StockItemController::class, 'export'])->name('stock.export');

        Route::resource('ativos', AssetController::class)
            ->except('destroy')->parameters(['ativos' => 'asset'])->names('assets');

        Route::resource('estoque', StockItemController::class)
            ->except('destroy')->parameters(['estoque' => 'item'])->names('stock');
        Route::post('/estoque/{item}/movimentar', [StockItemController::class, 'move'])->name('stock.move');

        Route::resource('licencas', LicenseController::class)->parameters(['licencas' => 'license'])->names('licenses');
        Route::post('/licencas/{license}/vagas', [LicenseController::class, 'assign'])->name('licenses.assign');
        Route::delete('/licencas/{license}/vagas/{assignment}', [LicenseController::class, 'unassign'])
            ->scopeBindings()->name('licenses.unassign');

        Route::resource('contratos', ContractController::class)
            ->except('show')->parameters(['contratos' => 'contract'])->names('contracts');
    });

    Route::middleware('can:infraestrutura')->prefix('inventario')->group(function () {
        Route::get('/servidores', [InfraController::class, 'index'])->name('infra.index');
        Route::get('/servidores/novo', [InfraController::class, 'createServer'])->name('servers.create');
        Route::post('/servidores', [InfraController::class, 'storeServer'])->name('servers.store');
        Route::get('/servidores/{server}/editar', [InfraController::class, 'editServer'])->name('servers.edit');
        Route::put('/servidores/{server}', [InfraController::class, 'updateServer'])->name('servers.update');
        Route::delete('/servidores/{server}', [InfraController::class, 'destroyServer'])->name('servers.destroy');

        Route::get('/dominios/novo', [InfraController::class, 'createDomain'])->name('domains.create');
        Route::post('/dominios', [InfraController::class, 'storeDomain'])->name('domains.store');
        Route::get('/dominios/{domain}/editar', [InfraController::class, 'editDomain'])->name('domains.edit');
        Route::put('/dominios/{domain}', [InfraController::class, 'updateDomain'])->name('domains.update');
        Route::delete('/dominios/{domain}', [InfraController::class, 'destroyDomain'])->name('domains.destroy');
    });

    // ---- Linhas telefônicas -------------------------------------------------
    Route::middleware('can:linhas')->group(function () {
        Route::get('/linhas/exportar/{format}', [PhoneLineController::class, 'export'])->name('phone-lines.export');
        Route::resource('linhas', PhoneLineController::class)->except('show')->parameters(['linhas' => 'phoneLine'])->names('phone-lines');
    });

    // ---- Celulares --------------------------------------------------------
    Route::middleware(['can:celulares', 'throttle:60,1'])
        ->prefix('celulares')->name('phones.')->group(function () {
            Route::get('/', [PhoneController::class, 'index'])->name('index');
            Route::get('/historico', [PhoneController::class, 'logs'])->name('logs');
            Route::get('/exportar/{format}', [PhoneController::class, 'export'])->name('export');
            Route::get('/novo', [PhoneController::class, 'create'])->name('create');
            Route::post('/', [PhoneController::class, 'store'])->name('store');
            Route::get('/{phone}/editar', [PhoneController::class, 'edit'])->name('edit');
            Route::put('/{phone}', [PhoneController::class, 'update'])->name('update');
            Route::delete('/{phone}', [PhoneController::class, 'destroy'])->name('destroy');
        });

    // ---- Vencimentos da empresa (rotina "vencimentos" ou responsável pelo item: ver o controller) --
    Route::prefix('vencimentos')->name('deadlines.')->group(function () {
        Route::get('/', [CompanyDeadlineController::class, 'index'])->name('index');
        Route::get('/novo', [CompanyDeadlineController::class, 'create'])->name('create');
        Route::post('/', [CompanyDeadlineController::class, 'store'])->name('store');
        Route::get('/{deadline}/editar', [CompanyDeadlineController::class, 'edit'])->name('edit');
        Route::put('/{deadline}', [CompanyDeadlineController::class, 'update'])->name('update');
        Route::delete('/{deadline}', [CompanyDeadlineController::class, 'destroy'])->name('destroy');
        Route::post('/{deadline}/renovar', [CompanyDeadlineController::class, 'renew'])->name('renew');
        Route::get('/{deadline}/documento', [CompanyDeadlineController::class, 'document'])->name('document');
    });

    // ---- Solicitações de compra (quem vê o quê: ver o controller) ------------
    Route::prefix('compras')->name('purchases.')->group(function () {
        Route::get('/', [PurchaseRequestController::class, 'index'])->name('index');
        Route::get('/nova', [PurchaseRequestController::class, 'create'])->name('create');
        Route::post('/', [PurchaseRequestController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::get('/{purchase}', [PurchaseRequestController::class, 'show'])->name('show');
        Route::get('/{purchase}/editar', [PurchaseRequestController::class, 'edit'])->name('edit');
        Route::put('/{purchase}', [PurchaseRequestController::class, 'update'])->name('update');
        Route::post('/{purchase}/decisao', [PurchaseRequestController::class, 'decide'])->name('decide');
        Route::post('/{purchase}/andamento', [PurchaseRequestController::class, 'progress'])->name('progress');
        Route::post('/{purchase}/cancelar', [PurchaseRequestController::class, 'cancel'])->name('cancel');
        Route::post('/{purchase}/observacao', [PurchaseRequestController::class, 'comment'])->name('comment');
        Route::get('/{purchase}/arquivo/{attachment}', [PurchaseRequestController::class, 'download'])->name('download');
    });

    // ---- Orçamento de compras por setor (diretoria) ---------------------------
    Route::middleware('can:diretoria')->group(function () {
        Route::get('/orcamentos', [SectorBudgetController::class, 'index'])->name('budgets.index');
        Route::put('/orcamentos', [SectorBudgetController::class, 'save'])->name('budgets.save');
    });

    // ---- Reuniões e tarefas (quem vê o quê: ver o controller) ---------------
    Route::resource('reunioes', MeetingController::class)->parameters(['reunioes' => 'meeting'])->names('meetings');
    Route::patch('/reunioes-tarefas/{task}', [MeetingController::class, 'updateTask'])->name('meetings.tasks.update');

    // ---- Metas por setor ----------------------------------------------------
    Route::prefix('metas')->name('goals.')->group(function () {
        Route::get('/', [GoalController::class, 'index'])->name('index');
        Route::post('/valores', [GoalController::class, 'saveValues'])->name('values');
        Route::get('/nova', [GoalController::class, 'create'])->name('create');
        Route::post('/', [GoalController::class, 'store'])->name('store');
        Route::get('/{goal}/editar', [GoalController::class, 'edit'])->name('edit');
        Route::put('/{goal}', [GoalController::class, 'update'])->name('update');
        Route::delete('/{goal}', [GoalController::class, 'destroy'])->name('destroy');
    });

    // ---- Comunicados --------------------------------------------------------
    Route::resource('comunicados', AnnouncementController::class)->parameters(['comunicados' => 'announcement'])->names('announcements');
    Route::post('/comunicados/{announcement}/ciente', [AnnouncementController::class, 'acknowledge'])->name('announcements.ack');
    Route::post('/comunicados/{announcement}/lembrar', [AnnouncementController::class, 'remind'])->middleware('throttle:5,1')->name('announcements.remind');

    // ---- Férias e ausências -------------------------------------------------
    Route::resource('ausencias', AbsenceController::class)->except('show')->parameters(['ausencias' => 'absence'])->names('absences');

    // ---- Pedidos aos setores (RH, Financeiro...) ----------------------------
    Route::prefix('pedidos')->name('sector-requests.')->group(function () {
        Route::get('/', [SectorRequestController::class, 'index'])->name('index');
        Route::get('/novo', [SectorRequestController::class, 'create'])->name('create');
        Route::post('/', [SectorRequestController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::get('/tipos', [SectorRequestController::class, 'types'])->name('types');
        Route::post('/tipos', [SectorRequestController::class, 'storeType'])->name('types.store');
        Route::put('/tipos/{type}', [SectorRequestController::class, 'updateType'])->name('types.update');
        Route::get('/{sectorRequest}', [SectorRequestController::class, 'show'])->whereNumber('sectorRequest')->name('show');
        Route::post('/{sectorRequest}/responder', [SectorRequestController::class, 'reply'])->name('reply');
        Route::post('/{sectorRequest}/responsavel', [SectorRequestController::class, 'assign'])->name('assign');
        Route::post('/{sectorRequest}/situacao', [SectorRequestController::class, 'status'])->name('status');
        Route::get('/{sectorRequest}/arquivo/{attachment}', [SectorRequestController::class, 'download'])->name('download');
    });

    // ---- Estoques dos setores (limpeza, cozinha...) -------------------------
    Route::resource('estoques', SupplyController::class)->except('destroy')->parameters(['estoques' => 'supply'])->names('supplies');
    Route::post('/estoques/{supply}/movimentar', [SupplyController::class, 'move'])->name('supplies.move');

    // ---- Patrimônio (fora da TI) --------------------------------------------
    Route::get('/patrimonio/exportar/{format}', [CompanyAssetController::class, 'export'])->name('patrimony.export');
    Route::resource('patrimonio', CompanyAssetController::class)->except('destroy')->parameters(['patrimonio' => 'patrimony'])->names('patrimony');

    // ---- Reembolsos ---------------------------------------------------------
    Route::resource('reembolsos', ExpenseClaimController::class)->except('destroy')->parameters(['reembolsos' => 'expense'])->names('expenses');
    Route::post('/reembolsos/{expense}/decisao', [ExpenseClaimController::class, 'decide'])->name('expenses.decide');
    Route::post('/reembolsos/{expense}/pago', [ExpenseClaimController::class, 'pay'])->name('expenses.pay');
    Route::post('/reembolsos/{expense}/cancelar', [ExpenseClaimController::class, 'cancel'])->name('expenses.cancel');
    Route::get('/reembolsos/{expense}/comprovante/{attachment}', [ExpenseClaimController::class, 'download'])->name('expenses.download');

    // ---- Políticas e documentos ---------------------------------------------
    Route::resource('documentos', PolicyController::class)->except('destroy')->parameters(['documentos' => 'policy'])->names('policies');
    Route::post('/documentos/{policy}/aceitar', [PolicyController::class, 'accept'])->name('policies.accept');
    Route::post('/documentos/{policy}/lembrar', [PolicyController::class, 'remind'])->middleware('throttle:5,1')->name('policies.remind');
    Route::get('/documentos/{policy}/versao/{version}/arquivo', [PolicyController::class, 'download'])->name('policies.download');

    // ---- Gestores: Meu setor e conversas individuais ------------------------
    Route::get('/meu-setor', MySectorController::class)->name('my-sector');
    Route::get('/conversas', [OneOnOneController::class, 'index'])->name('one-on-ones.index');
    Route::get('/conversas/{employee}', [OneOnOneController::class, 'person'])->name('one-on-ones.person');
    Route::post('/conversas/{employee}', [OneOnOneController::class, 'store'])->name('one-on-ones.store');
    Route::patch('/conversas-combinados/{item}', [OneOnOneController::class, 'toggleItem'])->name('one-on-ones.items.toggle');

    // ---- Projetos -----------------------------------------------------------
    Route::resource('projetos', ProjectController::class)->except('destroy')->parameters(['projetos' => 'project'])->names('projects');
    Route::post('/projetos/{project}/andamento', [ProjectController::class, 'progress'])->name('projects.progress');
    Route::patch('/projetos-marcos/{milestone}', [ProjectController::class, 'toggleMilestone'])->name('projects.milestones.toggle');

    // ---- Fornecedores e frota -----------------------------------------------
    Route::resource('fornecedores', SupplierController::class)->except('destroy')->parameters(['fornecedores' => 'supplier'])->names('suppliers');
    Route::resource('frota', VehicleController::class)->except('destroy')->parameters(['frota' => 'vehicle'])->names('vehicles');
    Route::post('/frota/{vehicle}/registro', [VehicleController::class, 'event'])->name('vehicles.event');

    // ---- Busca geral (Ctrl+K) -----------------------------------------------
    Route::get('/busca', GlobalSearchController::class)->middleware('throttle:120,1')->name('search');

    // ---- Painel da diretoria ------------------------------------------------
    Route::get('/diretoria', ExecutiveDashboardController::class)->middleware('can:diretoria')->name('executive.index');
    Route::get('/diretoria/pdf', [ExecutiveDashboardController::class, 'pdf'])->middleware(['can:diretoria', 'throttle:10,1'])->name('executive.pdf');

    // ---- Gestão (rotinas que o admin pode liberar para um setor) ----------
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/relatorio', Admin\ReportController::class)->middleware('can:relatorios')->name('reports.index');
        Route::get('/custos', Admin\ItCostController::class)->middleware('can:relatorios')->name('costs.index');

        Route::middleware('can:chamados.categorias')->group(function () {
            Route::get('/categorias', [Admin\CategoryController::class, 'index'])->name('categories.index');
            Route::post('/categorias', [Admin\CategoryController::class, 'store'])->name('categories.store');
            Route::put('/categorias', [Admin\CategoryController::class, 'saveAll'])->name('categories.save'); // salva todas de uma vez
        });

        Route::middleware('can:atendimento.configurar')->group(function () {
            Route::get('/atendimento', [Admin\ServiceSettingsController::class, 'index'])->name('service-settings.index');
            Route::put('/atendimento', [Admin\ServiceSettingsController::class, 'update'])->name('service-settings.update');
            Route::post('/atendimento/teams-teste', [Admin\ServiceSettingsController::class, 'testTeams'])->name('service-settings.teams-test');
            Route::post('/atendimento/feriados', [Admin\ServiceSettingsController::class, 'storeHoliday'])->name('service-settings.holidays.store');
            Route::post('/atendimento/feriados/nacionais', [Admin\ServiceSettingsController::class, 'importNationalHolidays'])->name('service-settings.holidays.national');
            Route::delete('/atendimento/feriados/{holiday}', [Admin\ServiceSettingsController::class, 'destroyHoliday'])->name('service-settings.holidays.destroy');

            Route::resource('catalogo', Admin\ServiceItemController::class)
                ->except('show')->parameters(['catalogo' => 'serviceItem'])->names('service-items');
        });

        Route::middleware('can:salas.cadastrar')->group(function () {
            Route::get('/salas', [Admin\RoomController::class, 'index'])->name('rooms.index');
            Route::put('/salas', [Admin\RoomController::class, 'save'])->name('rooms.save'); // salva todas de uma vez
        });
    });

    // ---- Administração (só administradores: quem dá acesso a quem) -------
    // Auditoria: só o superadministrador (TI).
    Route::get('/admin/auditoria', Admin\AuditLogController::class)->middleware('role:superadmin')->name('admin.audit.index');

    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/marca', [Admin\BrandingController::class, 'index'])->name('branding.index');
        Route::put('/marca', [Admin\BrandingController::class, 'update'])->name('branding.update');
        Route::get('/email', [Admin\EmailSettingsController::class, 'index'])->name('email-settings.index');
        Route::put('/email', [Admin\EmailSettingsController::class, 'update'])->name('email-settings.update');
        Route::post('/email/teste', [Admin\EmailSettingsController::class, 'sendTest'])->middleware('throttle:6,1')->name('email-settings.test');
        Route::post('/email/testar-caixa', [Admin\EmailSettingsController::class, 'testMailbox'])->middleware('throttle:6,1')->name('email-settings.test-mailbox');

        Route::get('/setores', [Admin\SectorController::class, 'index'])->name('sectors.index');
        Route::put('/setores', [Admin\SectorController::class, 'save'])->name('sectors.save'); // salva todos de uma vez

        Route::get('/usuarios/importar', [Admin\UserImportController::class, 'create'])->name('users.import');
        Route::post('/usuarios/importar', [Admin\UserImportController::class, 'store'])->name('users.import.store');
        Route::get('/usuarios/importar/modelo/{format}', [Admin\UserImportController::class, 'template'])->name('users.import.template');

        Route::resource('usuarios', Admin\UserController::class)
            ->except(['show', 'destroy'])
            ->parameters(['usuarios' => 'user'])
            ->names('users');
    });

    // Perfil (Breeze). A exclusão de conta foi removida: quem desativa usuários é o admin,
    // assim o histórico de chamados é preservado.
    Route::get('/perfil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/perfil', [ProfileController::class, 'update'])->name('profile.update');
});

require __DIR__.'/auth.php';
