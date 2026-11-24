<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\AccessReview;
use App\Models\Asset;
use App\Models\Category;
use App\Models\ChangeRequest;
use App\Models\Employee;
use App\Models\EmployeeProcess;
use App\Models\ItService;
use App\Models\KnowledgeArticle;
use App\Models\License;
use App\Models\LicenseAssignment;
use App\Models\Monitor;
use App\Models\Problem;
use App\Models\Sector;
use App\Models\Server;
use App\Models\StatusNotice;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\AccessReviewNotification;
use App\Services\MonitorProbe;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Base de conhecimento, admissão/desligamento, SLA de primeira resposta e impacto × urgência,
 * mapa de serviços, monitoramento e revisão de acessos.
 */
class ItsmPart2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    // ---- Base de conhecimento ------------------------------------------------

    public function test_users_see_only_published_public_articles_and_staff_sees_all(): void
    {
        $user = User::factory()->create();
        $tech = User::factory()->tecnico()->create();
        $public = KnowledgeArticle::create(['title' => 'Como configurar a impressora', 'body' => "## Passos\n1. Abra o painel", 'audience' => 'publico']);
        $internal = KnowledgeArticle::create(['title' => 'Reiniciar o servidor de arquivos', 'body' => 'x', 'audience' => 'interno']);
        $draft = KnowledgeArticle::create(['title' => 'Rascunho VPN', 'body' => 'x', 'published' => false]);

        $this->actingAs($user)->get(route('knowledge.index'))->assertOk()
            ->assertSee('Como configurar a impressora')->assertDontSee('Reiniciar o servidor')->assertDontSee('Rascunho VPN');
        $this->actingAs($user)->get(route('knowledge.show', $public))->assertOk()->assertSee('<h2>Passos</h2>', false);
        $this->actingAs($user)->get(route('knowledge.show', $internal))->assertNotFound();
        $this->actingAs($user)->get(route('knowledge.show', $draft))->assertNotFound();
        $this->actingAs($user)->get(route('knowledge.create'))->assertForbidden();

        $this->actingAs($tech)->get(route('knowledge.index'))->assertSee('Reiniciar o servidor')->assertSee('Rascunho VPN');

        // Busca e contadores
        $this->actingAs($user)->get(route('knowledge.index', ['q' => 'impressora']))->assertSee('Como configurar');
        $this->actingAs($user)->post(route('knowledge.helpful', $public));
        $this->actingAs($user)->post(route('knowledge.helpful', $public)); // mesma sessão: conta uma vez
        $this->assertSame(1, $public->fresh()->helpful);
        $this->assertSame(1, $public->fresh()->views);
    }

    public function test_article_body_html_is_escaped(): void
    {
        $article = KnowledgeArticle::create(['title' => 'Teste', 'body' => '<script>alert(1)</script> [link](javascript:alert(1))']);

        $this->actingAs(User::factory()->create())->get(route('knowledge.show', $article))
            ->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('href="javascript:', false);
    }

    public function test_suggestions_while_opening_a_ticket(): void
    {
        $user = User::factory()->create();
        KnowledgeArticle::create(['title' => 'Impressora não imprime', 'body' => 'x']);
        KnowledgeArticle::create(['title' => 'Impressora interna da TI', 'body' => 'x', 'audience' => 'interno']);
        KnowledgeArticle::create(['title' => 'Senha do e-mail', 'body' => 'x']);

        $this->actingAs($user)->getJson(route('knowledge.suggestions', ['q' => 'a impressora do financeiro']))
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.title', 'Impressora não imprime');
    }

    public function test_ticket_and_problem_become_articles(): void
    {
        $tech = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->status(TicketStatus::Resolvido)->create(['title' => 'VPN não conecta', 'description' => 'Erro 809']);
        $ticket->replies()->create(['user_id' => $tech->id, 'body' => 'Libere a porta UDP 500 no roteador de casa.']);
        $problem = Problem::create(['title' => 'Link instável', 'description' => 'Lentidão', 'workaround' => 'Use o 4G']);

        $this->actingAs($tech)->get(route('knowledge.create', ['chamado' => $ticket->id]))->assertOk()
            ->assertSee('VPN não conecta')->assertSee('Libere a porta UDP 500');
        $this->actingAs($tech)->get(route('knowledge.create', ['problema' => $problem->id]))->assertOk()
            ->assertSee('Erro conhecido: Link instável')->assertSee('Use o 4G');

        $this->actingAs($tech)->post(route('knowledge.store'), [
            'title' => 'VPN: erro 809', 'body' => 'Libere a porta', 'audience' => 'publico', 'published' => '1', 'source_ticket_id' => $ticket->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame($ticket->id, KnowledgeArticle::firstOrFail()->source_ticket_id);
        $this->assertTrue($ticket->events()->where('description', 'like', 'Virou artigo%')->exists());
    }

    // ---- Admissão e desligamento --------------------------------------------

    public function test_admission_creates_checklist_and_ticket_for_it(): void
    {
        $rh = User::factory()->withPermissions([Permission::EmployeesManage])->create();
        $sector = Sector::factory()->create(['name' => 'Financeiro']);

        $this->actingAs($rh)->post(route('employee-processes.store'), [
            'type' => 'admissao', 'person_name' => 'Carla Nova', 'sector_id' => $sector->id, 'effective_date' => now()->addDays(10)->toDateString(),
        ])->assertSessionHasNoErrors();

        $process = EmployeeProcess::firstOrFail();
        $this->assertGreaterThanOrEqual(6, $process->items()->count());
        $this->assertNotNull($process->ticket);
        $this->assertStringContainsString('Admissão: Carla Nova', $process->ticket->title);
        $this->assertSame(TicketPriority::Media, $process->ticket->priority);

        // Usuário comum não acessa
        $this->actingAs(User::factory()->create())->get(route('employee-processes.index'))->assertForbidden();
    }

    public function test_offboarding_checklist_lists_what_the_person_has_and_completing_resolves_the_ticket(): void
    {
        $tech = User::factory()->tecnico()->create();
        $account = User::factory()->create(['email' => 'joao@empresa.test']);
        $employee = Employee::factory()->create(['name' => 'João Saída', 'email' => 'joao@empresa.test', 'user_id' => $account->id]);
        $asset = Asset::create(['tag' => 'NB-9', 'name' => 'Notebook', 'type' => 'notebook', 'status' => 'em_uso', 'employee_id' => $employee->id]);
        $license = License::factory()->create(['name' => 'Office 365']);
        LicenseAssignment::create(['license_id' => $license->id, 'employee_id' => $employee->id]);

        $this->actingAs($tech)->post(route('employee-processes.store'), [
            'type' => 'desligamento', 'employee_id' => $employee->id, 'effective_date' => now()->toDateString(),
        ])->assertSessionHasNoErrors();

        $process = EmployeeProcess::firstOrFail();
        $titles = $process->items()->pluck('title')->join("\n");
        $this->assertStringContainsString('Recolher o equipamento NB-9 Notebook', $titles);
        $this->assertStringContainsString('Liberar a licença Office 365', $titles);
        $this->assertStringContainsString('E-mail joao@empresa.test', $titles);
        $this->assertStringContainsString('Desativar o acesso ao painel (joao@empresa.test)', $titles);
        $this->assertSame(TicketPriority::Alta, $process->ticket->priority); // sai hoje

        $this->actingAs($tech)->get(route('employee-processes.show', $process))->assertOk()->assertSee('João Saída');

        foreach ($process->items as $item) {
            $this->actingAs($tech)->post(route('employee-processes.items.toggle', [$process, $item]));
        }

        $process->refresh();
        $this->assertSame('concluido', $process->status);
        $this->assertSame(TicketStatus::Resolvido, $process->ticket->fresh()->status);
    }

    // ---- SLA: primeira resposta, impacto × urgência, prazo por categoria ----

    public function test_priority_comes_from_impact_and_urgency(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create();

        $this->actingAs($user)->post(route('tickets.store'), [
            'title' => 'Sistema fora', 'description' => 'Ninguém consegue faturar', 'category_id' => $category->id,
            'impact' => 'empresa', 'urgency' => 'alta',
        ])->assertSessionHasNoErrors();

        $ticket = Ticket::firstOrFail();
        $this->assertSame(TicketPriority::Urgente, $ticket->priority);
        $this->assertSame('empresa', $ticket->impact);
        $this->assertNotNull($ticket->first_response_due_at);

        $this->actingAs($user)->post(route('tickets.store'), [
            'title' => 'Mouse ruim', 'description' => 'x', 'category_id' => $category->id, 'impact' => 'individual', 'urgency' => 'baixa',
        ]);
        $this->assertSame(TicketPriority::Baixa, Ticket::latest('id')->first()->priority);
    }

    public function test_first_public_reply_from_it_is_recorded(): void
    {
        $this->travelTo('2026-11-19 09:00'); // quinta, horário de expediente
        $tech = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create(['priority' => TicketPriority::Alta]);
        $this->assertSame('2026-11-19 10:00', $ticket->first_response_due_at->format('Y-m-d H:i'));

        $this->travel(20)->minutes();
        $this->actingAs($tech)->post(route('tickets.replies.store', $ticket), ['body' => 'nota', 'is_internal' => '1']);
        $this->assertNull($ticket->fresh()->first_response_at); // nota interna não conta

        $this->actingAs($tech)->post(route('tickets.replies.store', $ticket), ['body' => 'Estou vendo!']);
        $this->assertTrue($ticket->fresh()->metFirstResponse());
    }

    public function test_tickets_without_first_response_show_on_the_sla_board(): void
    {
        $this->travelTo('2026-11-19 09:00');
        $tech = User::factory()->tecnico()->create();
        Ticket::factory()->create(['priority' => TicketPriority::Urgente, 'title' => 'Ninguém respondeu']);
        $this->travel(2)->hours();

        $this->actingAs($tech)->get(route('sla.index'))->assertOk();
        $this->assertSame(1, Ticket::awaitingFirstResponse()->count());
        $this->actingAs($tech)->get(route('tickets.index', ['status' => 'sem_resposta']))->assertSee('Ninguém respondeu');
    }

    public function test_category_with_its_own_deadline(): void
    {
        $this->travelTo('2026-11-19 09:00');
        $admin = User::factory()->superAdmin()->create();
        $category = Category::factory()->create(['name' => 'Acesso']);

        $this->actingAs($admin)->put(route('admin.categories.save'), ['categories' => [
            $category->id => ['name' => 'Acesso', 'active' => '1', 'assignment_mode' => 'manual', 'sla_hours' => '2'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(2, $category->fresh()->sla_hours);

        $ticket = Ticket::factory()->create(['category_id' => $category->id, 'priority' => TicketPriority::Baixa]);
        $this->assertSame('2026-11-19 11:00', $ticket->due_at->format('Y-m-d H:i')); // 2h, não as 72h da prioridade baixa
    }

    // ---- Mapa de serviços e monitoramento --------------------------------

    private function fakeProbe(bool $ok): void
    {
        $this->mock(MonitorProbe::class, fn ($m) => $m->shouldReceive('probe')->andReturn(
            $ok ? ['ok' => true, 'latency' => 12, 'error' => null] : ['ok' => false, 'latency' => null, 'error' => 'sem resposta']
        ));
    }

    public function test_service_map_shows_dependencies_and_impact(): void
    {
        $tech = User::factory()->tecnico()->create();
        $server = Server::create(['hostname' => 'SRV-MAIL', 'ip_address' => '10.0.0.20', 'kind' => 'vm', 'status' => 'online']);
        $internet = ItService::create(['name' => 'Internet', 'criticality' => 'alta']);

        $this->actingAs($tech)->post(route('services.store'), [
            'name' => 'E-mail', 'criticality' => 'alta',
            'components' => ['servidor' => [$server->id], 'servico' => [$internet->id]],
        ])->assertSessionHasNoErrors();

        $email = ItService::where('name', 'E-mail')->firstOrFail();
        $this->assertSame([$server->id], $email->componentIds('servidor'));
        $this->assertTrue($internet->dependents()->contains($email));

        // Internet cai → e-mail aparece como afetado
        Monitor::create(['name' => 'Link', 'type' => 'ping', 'target' => '8.8.8.8', 'it_service_id' => $internet->id, 'status' => 'fora']);
        $this->assertSame('fora', $internet->fresh()->status());
        $this->assertSame('afetado', $email->fresh()->status());

        $this->actingAs($tech)->get(route('services.show', $email))->assertOk()->assertSee('SRV-MAIL')->assertSee('Internet');
        $this->actingAs($tech)->get(route('services.index'))->assertOk()->assertSee('Afetado');
    }

    public function test_monitor_opens_incident_and_notice_after_three_failures_and_closes_when_back(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $service = ItService::create(['name' => 'E-mail', 'criticality' => 'alta']);
        $monitor = Monitor::create(['name' => 'IMAP', 'type' => 'porta', 'target' => 'imap.exemplo.test', 'port' => 993, 'it_service_id' => $service->id, 'created_by' => $admin->id]);

        $this->fakeProbe(false);
        $this->artisan('monitor:verificar')->assertSuccessful();
        $this->artisan('monitor:verificar');
        $this->assertNull($monitor->fresh()->ticket_id); // 2 falhas: ainda não
        $this->artisan('monitor:verificar');

        $monitor->refresh();
        $this->assertSame('fora', $monitor->status);
        $this->assertSame('🔴 E-mail fora do ar', $monitor->ticket->title);
        $this->assertSame(TicketPriority::Urgente, $monitor->ticket->priority);
        $this->assertTrue(StatusNotice::current()->where('title', 'like', 'E-mail fora do ar%')->exists());

        // Mais falhas não abrem outro chamado
        $this->artisan('monitor:verificar');
        $this->assertSame(1, Ticket::count());

        $ticket = $monitor->ticket;
        $this->fakeProbe(true);
        $this->artisan('monitor:verificar');

        $monitor->refresh();
        $this->assertSame('no_ar', $monitor->status);
        $this->assertNull($monitor->ticket_id);
        $this->assertSame(TicketStatus::Resolvido, $ticket->fresh()->status);
        $this->assertFalse(StatusNotice::current()->exists());
    }

    public function test_monitor_form_validates_targets_and_tests_right_away(): void
    {
        $tech = User::factory()->tecnico()->create();
        $this->fakeProbe(true);

        $this->actingAs($tech)->post(route('monitors.store'), ['name' => 'X', 'type' => 'ping', 'target' => '10.0.0.1 & del *'])
            ->assertSessionHasErrors('target');
        $this->actingAs($tech)->post(route('monitors.store'), ['name' => 'X', 'type' => 'porta', 'target' => '10.0.0.1'])
            ->assertSessionHasErrors('port');

        $this->actingAs($tech)->post(route('monitors.store'), ['name' => 'Servidor', 'type' => 'ping', 'target' => '10.0.0.217', 'active' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame('no_ar', Monitor::firstOrFail()->status);

        $this->actingAs(User::factory()->create())->get(route('monitors.index'))->assertForbidden();
    }

    public function test_ping_latency_comes_from_the_ping_output(): void
    {
        $this->assertSame(12, MonitorProbe::pingTime(['Reply from 10.0.0.10: bytes=32 time=12ms TTL=128']));
        $this->assertSame(3, MonitorProbe::pingTime(['Resposta de 10.0.0.10: bytes=32 tempo=3ms TTL=128']));
        $this->assertSame(0, MonitorProbe::pingTime(['Reply from 10.0.0.10: bytes=32 time<1ms TTL=128']));
        $this->assertSame(1, MonitorProbe::pingTime(['64 bytes from 10.0.0.10: icmp_seq=1 ttl=64 time=0.512 ms']));
        $this->assertNull(MonitorProbe::pingTime(['Request timed out.']));
    }

    public function test_change_lists_affected_services_in_the_notice(): void
    {
        $tech = User::factory()->tecnico()->create();
        $service = ItService::create(['name' => 'Internet']);

        $this->actingAs($tech)->post(route('changes.store'), [
            'title' => 'Troca do roteador', 'description' => 'x', 'risk' => 'baixo', 'scheduled_start' => now()->addDays(2)->format('Y-m-d H:i'),
            'services' => [$service->id],
        ])->assertSessionHasNoErrors();

        $change = ChangeRequest::firstOrFail();
        $this->assertTrue($change->services->contains($service));
        $this->actingAs($tech)->post(route('changes.announce', $change));
        $this->assertStringStartsWith('Afeta: Internet.', StatusNotice::firstOrFail()->message);
    }

    // ---- Revisão de acessos -----------------------------------------------

    public function test_quarterly_access_review_goes_to_managers_and_removals_become_a_ticket(): void
    {
        $this->travelTo('2026-10-01 08:00');
        $admin = User::factory()->superAdmin()->create();
        $manager = User::factory()->create(['name' => 'Gestora']);
        $sector = Sector::factory()->withPermissions([Permission::TicketsOpen, Permission::Phones])->create(['name' => 'Financeiro', 'manager_id' => $manager->id]);
        $ana = User::factory()->create(['name' => 'Ana', 'sector_id' => $sector->id]);
        $beto = User::factory()->create(['name' => 'Beto', 'sector_id' => $sector->id]);

        $this->artisan('acessos:revisao')->assertSuccessful();
        $this->artisan('acessos:revisao'); // não duplica

        $review = AccessReview::where('sector_id', $sector->id)->firstOrFail();
        $this->assertSame('2026-T4', $review->period);
        $this->assertSame($manager->id, $review->reviewer_id);
        $this->assertSame(2, $review->items()->count());
        $this->assertContains('Celulares', $review->items()->where('user_id', $ana->id)->first()->permissions);
        $this->assertSame(1, AccessReview::where('sector_id', $sector->id)->count());
        $this->assertTrue(AccessReview::whereNull('sector_id')->exists()); // revisão dos administradores
        Notification::assertSentTo($manager, AccessReviewNotification::class);

        // Outra pessoa não acessa; a gestora decide
        $this->actingAs($ana)->get(route('access-reviews.show', $review))->assertForbidden();
        $this->actingAs($manager)->get(route('access-reviews.index'))->assertOk()->assertSee('Financeiro');

        $items = $review->items->keyBy('user_id');
        $this->actingAs($manager)->post(route('access-reviews.complete', $review), [
            'decision' => [$items[$ana->id]->id => 'manter', $items[$beto->id]->id => 'remover'],
        ])->assertSessionHasErrors('comment.'.$items[$beto->id]->id);

        $this->actingAs($manager)->post(route('access-reviews.complete', $review), [
            'decision' => [$items[$ana->id]->id => 'manter', $items[$beto->id]->id => 'remover'],
            'comment' => [$items[$beto->id]->id => 'Mudou para Vendas, não usa mais o cofre'],
        ])->assertSessionHasNoErrors();

        $review->refresh();
        $this->assertNotNull($review->completed_at);
        $this->assertStringContainsString('Beto', $review->ticket->description);
        $this->assertStringContainsString('não usa mais o cofre', $review->ticket->description);

        $this->assertTrue(collect(app(Schedule::class)->events())->contains(fn ($e) => str_contains((string) $e->command, 'acessos:revisao')));
    }

    public function test_all_new_pages_render(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $service = ItService::create(['name' => 'Painel']);
        $monitor = Monitor::create(['name' => 'Painel', 'type' => 'site', 'target' => 'http://10.0.0.217', 'it_service_id' => $service->id]);
        $article = KnowledgeArticle::create(['title' => 'Artigo', 'body' => 'x']);

        foreach ([
            route('knowledge.index'), route('knowledge.create'), route('knowledge.show', $article), route('knowledge.edit', $article),
            route('employee-processes.index'), route('employee-processes.create'), route('employee-processes.create', ['tipo' => 'desligamento']),
            route('services.index'), route('services.create'), route('services.show', $service), route('services.edit', $service),
            route('monitors.index'), route('monitors.create'), route('monitors.edit', $monitor),
            route('access-reviews.index'), route('tickets.create'), route('admin.categories.index'), route('changes.create'),
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }
}
