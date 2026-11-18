<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CannedReplyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\Inventory\AssetController;
use App\Http\Controllers\Inventory\ContractController;
use App\Http\Controllers\Inventory\InfraController;
use App\Http\Controllers\Inventory\LicenseController;
use App\Http\Controllers\Inventory\StockItemController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RecurringTicketController;
use App\Http\Controllers\ServiceRequestController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TicketReplyController;
use App\Http\Controllers\TicketTimeEntryController;
use App\Http\Controllers\TicketWatcherController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\VaultController;
use App\Http\Controllers\VaultImportController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/painel');

Route::middleware('auth')->group(function () {
    Route::get('/painel', DashboardController::class)->name('dashboard');

    // ---- Chamados --------------------------------------------------------
    Route::get('/chamados', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('/chamados/novo', [TicketController::class, 'create'])->middleware('can:chamados.abrir')->name('tickets.create');
    Route::get('/chamados/exportar/{format}', [TicketController::class, 'export'])->name('tickets.export');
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
    Route::post('/aprovacoes/{ticket}', [ApprovalController::class, 'decide'])->name('approvals.decide');
    Route::post('/chamados/{ticket}/acompanhantes', [TicketWatcherController::class, 'store'])->name('tickets.watchers.store');
    Route::delete('/chamados/{ticket}/acompanhantes/{user}', [TicketWatcherController::class, 'destroy'])->name('tickets.watchers.destroy');
    Route::post('/chamados/{ticket}/horas', [TicketTimeEntryController::class, 'store'])->name('tickets.time.store');
    Route::delete('/chamados/{ticket}/horas/{timeEntry}', [TicketTimeEntryController::class, 'destroy'])->scopeBindings()->name('tickets.time.destroy');
    Route::get('/chamados/{ticket}/anexos/{attachment}', [AttachmentController::class, 'download'])
        ->scopeBindings()
        ->name('attachments.download');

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

    // ---- Cofre de e-mails (só TI + código do autenticador a cada 15 min) --
    Route::middleware('can:cofre')->group(function () {
        Route::get('/cofre/verificacao', [TwoFactorController::class, 'challenge'])->name('vault.two-factor');
        Route::post('/cofre/verificacao', [TwoFactorController::class, 'verify'])->name('vault.two-factor.verify');
    });

    Route::middleware(['can:cofre', 'vault.2fa', 'throttle:60,1'])
        ->prefix('cofre')->name('vault.')->group(function () {
            Route::get('/', [VaultController::class, 'index'])->name('index');
            Route::get('/historico', [VaultController::class, 'logs'])->name('logs');
            Route::get('/importar', [VaultImportController::class, 'create'])->name('import');
            Route::post('/importar', [VaultImportController::class, 'store'])->name('import.store');
            Route::get('/importar/modelo/{format}', [VaultImportController::class, 'template'])->name('import.template');
            Route::get('/nova', [VaultController::class, 'create'])->name('create');
            Route::post('/', [VaultController::class, 'store'])->name('store');
            Route::get('/{account}/editar', [VaultController::class, 'edit'])->name('edit');
            Route::put('/{account}', [VaultController::class, 'update'])->name('update');
            Route::delete('/{account}', [VaultController::class, 'destroy'])->name('destroy');
            Route::post('/{account}/revelar', [VaultController::class, 'reveal'])->name('reveal');
        });

    // ---- Gestão (rotinas que o admin pode liberar para um setor) ----------
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/relatorio', Admin\ReportController::class)->middleware('can:relatorios')->name('reports.index');

        Route::middleware('can:chamados.categorias')->group(function () {
            Route::get('/categorias', [Admin\CategoryController::class, 'index'])->name('categories.index');
            Route::post('/categorias', [Admin\CategoryController::class, 'store'])->name('categories.store');
            Route::put('/categorias', [Admin\CategoryController::class, 'saveAll'])->name('categories.save'); // salva todas de uma vez
        });

        Route::middleware('can:atendimento.configurar')->group(function () {
            Route::get('/atendimento', [Admin\ServiceSettingsController::class, 'index'])->name('service-settings.index');
            Route::put('/atendimento', [Admin\ServiceSettingsController::class, 'update'])->name('service-settings.update');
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
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/marca', [Admin\BrandingController::class, 'index'])->name('branding.index');
        Route::put('/marca', [Admin\BrandingController::class, 'update'])->name('branding.update');

        Route::get('/setores', [Admin\SectorController::class, 'index'])->name('sectors.index');
        Route::put('/setores', [Admin\SectorController::class, 'save'])->name('sectors.save'); // salva todos de uma vez

        Route::get('/usuarios/importar', [Admin\UserImportController::class, 'create'])->name('users.import');
        Route::post('/usuarios/importar', [Admin\UserImportController::class, 'store'])->name('users.import.store');
        Route::get('/usuarios/importar/modelo/{format}', [Admin\UserImportController::class, 'template'])->name('users.import.template');

        Route::delete('/usuarios/{user}/duas-etapas', [Admin\UserController::class, 'resetTwoFactor'])->name('users.two-factor.reset');

        Route::resource('usuarios', Admin\UserController::class)
            ->except(['show', 'destroy'])
            ->parameters(['usuarios' => 'user'])
            ->names('users');
    });

    // Perfil (Breeze). A exclusão de conta foi removida: quem desativa usuários é o admin,
    // assim o histórico de chamados é preservado.
    Route::get('/perfil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/perfil', [ProfileController::class, 'update'])->name('profile.update');

    // Verificação em duas etapas (configurada pela própria pessoa)
    Route::post('/perfil/duas-etapas', [TwoFactorController::class, 'enable'])->name('two-factor.enable');
    Route::post('/perfil/duas-etapas/confirmar', [TwoFactorController::class, 'confirm'])->name('two-factor.confirm');
    Route::delete('/perfil/duas-etapas/configuracao', [TwoFactorController::class, 'cancel'])->name('two-factor.cancel');
    Route::delete('/perfil/duas-etapas', [TwoFactorController::class, 'disable'])->name('two-factor.disable');
});

require __DIR__.'/auth.php';
