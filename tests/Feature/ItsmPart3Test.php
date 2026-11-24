<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Jobs\SendTeamsMessage;
use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Employee;
use App\Models\License;
use App\Models\LicenseAssignment;
use App\Models\Monitor;
use App\Models\SavedView;
use App\Models\Sector;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketNotification;
use App\Services\TicketOpener;
use App\Support\ItCosts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Sininho, Teams, avaliação por e-mail, ações em lote/filas, auditoria e custos de TI. */
class ItsmPart3Test extends TestCase
{
    use RefreshDatabase;

    // ---- Sininho ------------------------------------------------------------

    private function notify(User $user, Ticket $ticket, string $title = 'Nova resposta'): string
    {
        $user->notifications()->create([
            'id' => $id = (string) Str::uuid(),
            'type' => TicketNotification::class,
            'data' => ['title' => $title, 'ticket_id' => $ticket->id, 'url' => route('tickets.show', $ticket)],
        ]);

        return $id;
    }

    public function test_ticket_notifications_also_go_to_the_bell(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $user->id]);
        $n = new TicketNotification($ticket, 'resposta', 'Nova resposta no seu chamado', intro: 'A TI respondeu.');

        $this->assertSame(['mail', 'database'], $n->via($user));
        $this->assertSame('Nova resposta no seu chamado', $n->toArray($user)['title']);
        $this->assertSame($ticket->id, $n->toArray($user)['ticket_id']);
    }

    public function test_bell_lists_opens_and_marks_notifications_as_read(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $user->id]);
        $other = Ticket::factory()->create(['requester_id' => $user->id]);
        $id = $this->notify($user, $ticket, 'Seu chamado foi solucionado');
        $this->notify($user, $other);

        $this->actingAs($user)->get(route('notifications.index'))->assertOk()->assertSee('Seu chamado foi solucionado');
        $this->actingAs($user)->get(route('dashboard'))->assertSee('Notificações');

        $this->actingAs($user)->get(route('notifications.open', $id))->assertRedirect(route('tickets.show', $ticket));
        $this->assertSame(1, $user->unreadNotifications()->count());

        // Abrir o chamado também marca os avisos dele como lidos
        $this->actingAs($user)->get(route('tickets.show', $other));
        $this->assertSame(0, $user->unreadNotifications()->count());

        // Ninguém abre aviso de outra pessoa
        $foreign = $this->notify(User::factory()->create(), $ticket);
        $this->actingAs($user)->get(route('notifications.open', $foreign))->assertNotFound();
    }

    // ---- Teams --------------------------------------------------------------

    public function test_urgent_tickets_go_to_teams_when_configured(): void
    {
        Notification::fake();
        Bus::fake([SendTeamsMessage::class]);
        $user = User::factory()->create();

        Ticket::factory()->make(); // sem webhook: nada
        app(TicketOpener::class)->open($user, ['title' => 'Servidor caiu', 'description' => 'x', 'priority' => 'urgente']);
        Bus::assertNotDispatched(SendTeamsMessage::class);

        Setting::putMany(['teams.webhook' => 'https://exemplo.webhook.office.com/abc', 'teams.urgentes' => true]);
        app(TicketOpener::class)->open($user, ['title' => 'Mouse', 'description' => 'x', 'priority' => 'media']);
        Bus::assertNotDispatched(SendTeamsMessage::class);

        app(TicketOpener::class)->open($user, ['title' => 'ERP fora', 'description' => 'x', 'priority' => 'urgente']);
        Bus::assertDispatched(SendTeamsMessage::class, fn ($job) => str_contains($job->title, 'Chamado urgente') && $job->text === 'ERP fora');

        $payload = SendTeamsMessage::payload('Título', 'Texto', ['Prioridade' => 'Alta'], 'https://painel/x');
        $this->assertSame('application/vnd.microsoft.card.adaptive', $payload['attachments'][0]['contentType']);
        $this->assertSame('Abrir no painel', $payload['attachments'][0]['content']['actions'][0]['title']);
    }

    public function test_teams_settings_and_test_button(): void
    {
        Http::fake(['*' => Http::response('', 202)]);
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)->put(route('admin.service-settings.update'), [
            'dias' => [1, 2, 3, 4, 5], 'inicio' => '08:00', 'fim' => '18:00', 'aviso_minutos' => 60, 'fechar_apos_dias' => 3,
            'teams_webhook' => 'https://exemplo.webhook.office.com/abc', 'teams_urgentes' => '1', 'teams_atrasos' => '0', 'teams_monitor' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame('https://exemplo.webhook.office.com/abc', Setting::get('teams.webhook'));
        $this->assertFalse(Setting::get('teams.atrasos'));

        $this->actingAs($admin)->post(route('admin.service-settings.teams-test'))->assertSessionHas('status');
        Http::assertSent(fn ($r) => $r->url() === 'https://exemplo.webhook.office.com/abc');
    }

    // ---- Avaliação por e-mail ---------------------------------------------

    public function test_resolved_email_has_rating_links_only_for_the_requester(): void
    {
        $requester = User::factory()->create();
        $watcher = User::factory()->create();
        $ticket = Ticket::factory()->status(TicketStatus::Resolvido)->create(['requester_id' => $requester->id]);
        $n = new TicketNotification($ticket, 'resolvido', 'Solucionado', askRating: true);

        $this->assertCount(5, $n->toMail($requester)->viewData['rateUrls']);
        $this->assertSame([], $n->toMail($watcher)->viewData['rateUrls']);
        $this->assertStringContainsString('★★★★★', (string) $n->toMail($requester)->render());
    }

    public function test_rating_link_shows_a_confirmation_and_saving_closes_the_ticket(): void
    {
        $requester = User::factory()->create();
        $ticket = Ticket::factory()->status(TicketStatus::Resolvido)->create(['requester_id' => $requester->id]);
        $url = TicketNotification::ratingUrls($ticket)[4];

        // Abrir o link (ex.: filtro de e-mail) não grava nada
        $this->get($url)->assertOk()->assertSee('Enviar avaliação');
        $this->assertNull($ticket->fresh()->rating);

        // Link alterado é recusado
        $this->get(str_replace('/4?', '/5?', $url))->assertForbidden();

        $post = URL::temporarySignedRoute('ratings.store', now()->addHour(), ['ticket' => $ticket->id]);
        $this->post($post, ['rating' => 4, 'rating_comment' => 'Rápido!'])->assertOk()->assertSee('Obrigado');

        $ticket->refresh();
        $this->assertSame(4, $ticket->rating);
        $this->assertSame('Rápido!', $ticket->rating_comment);
        $this->assertSame(TicketStatus::Fechado, $ticket->status);
        $this->assertTrue($ticket->events()->where('description', 'like', '%por e-mail%')->exists());

        // Segunda avaliação não substitui
        $this->post($post, ['rating' => 1])->assertSee('já foi avaliado');
        $this->assertSame(4, $ticket->fresh()->rating);
    }

    public function test_reopened_ticket_cannot_be_rated_yet(): void
    {
        $ticket = Ticket::factory()->create(['status' => TicketStatus::EmAndamento]);

        $this->get(TicketNotification::ratingUrls($ticket)[5])->assertOk()->assertSee('ainda está em atendimento');
    }

    // ---- Ações em lote e filas -------------------------------------------

    public function test_bulk_actions_update_many_tickets_with_history(): void
    {
        Notification::fake();
        $tech = User::factory()->tecnico()->create();
        $other = User::factory()->tecnico()->create(['name' => 'Bia']);
        $a = Ticket::factory()->create(['priority' => TicketPriority::Baixa]);
        $b = Ticket::factory()->create(['priority' => TicketPriority::Baixa]);
        $pending = Ticket::factory()->create(['status' => TicketStatus::AguardandoAprovacao]);

        $this->actingAs($tech)->post(route('tickets.bulk'), [
            'ids' => [$a->id, $b->id, $pending->id], 'assignee' => (string) $other->id, 'priority' => 'alta',
        ])->assertSessionHas('status', fn ($s) => str_contains($s, '2 chamado(s)') && str_contains($s, '1 ignorado'));

        foreach ([$a, $b] as $t) {
            $t->refresh();
            $this->assertSame($other->id, $t->assignee_id);
            $this->assertSame(TicketPriority::Alta, $t->priority);
            $this->assertTrue($t->events()->where('description', 'Responsável definido: Bia')->exists());
        }
        $this->assertNull($pending->fresh()->assignee_id);

        $this->actingAs($tech)->post(route('tickets.bulk'), ['ids' => [$a->id], 'status' => 'resolvido']);
        $this->assertSame(TicketStatus::Resolvido, $a->fresh()->status);

        $this->actingAs($tech)->post(route('tickets.bulk'), ['ids' => [$a->id]])->assertSessionHas('error');
        $this->actingAs(User::factory()->create())->post(route('tickets.bulk'), ['ids' => [$b->id], 'priority' => 'baixa'])->assertForbidden();
    }

    public function test_saved_views_with_counts(): void
    {
        $tech = User::factory()->tecnico()->create();
        Ticket::factory()->count(2)->create(['priority' => TicketPriority::Urgente]);
        Ticket::factory()->create(['priority' => TicketPriority::Baixa]);

        $this->actingAs($tech)->post(route('tickets.views.store'), ['name' => 'Urgentes', 'query' => 'priority=urgente&page=3&hack=1'])
            ->assertRedirect(route('tickets.index', ['priority' => 'urgente']));

        $view = SavedView::firstOrFail();
        $this->assertSame(['priority' => 'urgente'], $view->filters);

        $views = $this->actingAs($tech)->get(route('tickets.index'))->assertOk()->assertSee('Urgentes')->viewData('views');
        $this->assertSame(2, $views->firstWhere('name', 'Urgentes')['count']);
        $this->assertSame(3, $views->firstWhere('name', 'Sem responsável')['count']);

        $this->actingAs(User::factory()->tecnico()->create())->delete(route('tickets.views.destroy', $view))->assertForbidden();
        $this->actingAs($tech)->delete(route('tickets.views.destroy', $view));
        $this->assertSame(0, SavedView::count());
    }

    // ---- Auditoria ----------------------------------------------------------

    public function test_changes_to_users_sectors_and_settings_are_audited_without_secrets(): void
    {
        $admin = User::factory()->superAdmin()->create(['name' => 'Chefe']);
        $this->actingAs($admin);

        $user = User::factory()->create(['name' => 'Ana']);
        $user->update(['name' => 'Ana Souza', 'password' => 'nova-senha-123']);
        $sector = Sector::factory()->create(['name' => 'Financeiro']);
        $sector->syncPermissions([Permission::Phones]);
        Setting::put('automacao.fechar_apos_dias', 7);

        $log = AuditLog::where('event', 'alterado')->where('subject_type', 'Usuário')->firstOrFail();
        $this->assertSame(['Ana', 'Ana Souza'], $log->changes['name']);
        $this->assertSame(['(oculta)', '(alterada)'], $log->changes['password']);
        $this->assertStringNotContainsString('nova-senha', json_encode(AuditLog::all()));
        $this->assertSame('Chefe', $log->user_name);

        $this->assertTrue(AuditLog::where('subject_type', 'Permissão de setor')->where('subject_label', 'Financeiro: Celulares')->exists());
        $this->assertTrue(AuditLog::where('subject_type', 'Configuração')->where('subject_label', 'automacao.fechar_apos_dias')->exists());

        // Teste automático do monitor (a cada minuto) não enche a auditoria
        $monitor = Monitor::create(['name' => 'Ping', 'type' => 'ping', 'target' => '10.0.0.1']);
        $before = AuditLog::count();
        $monitor->update(['status' => 'no_ar', 'latency_ms' => 3, 'last_checked_at' => now()]);
        $this->assertSame($before, AuditLog::count());

        $this->get(route('admin.audit.index'))->assertOk()->assertSee('Ana Souza');
        $this->actingAs(User::factory()->tecnico()->create())->get(route('admin.audit.index'))->assertForbidden();
    }

    public function test_logins_and_failed_logins_are_audited(): void
    {
        $user = User::factory()->create(['email' => 'ana@empresa.test']);

        $this->post('/login', ['email' => 'ana@empresa.test', 'password' => 'errada']);
        $this->post('/login', ['email' => 'ana@empresa.test', 'password' => 'password']);

        $this->assertTrue(AuditLog::where('event', 'login_falhou')->where('subject_label', 'ana@empresa.test')->exists());
        $this->assertTrue(AuditLog::where('event', 'login')->where('user_id', $user->id)->exists());
        $this->assertStringNotContainsString('errada', json_encode(AuditLog::all()));
    }

    // ---- Custos de TI -------------------------------------------------------

    public function test_it_costs_by_month_sector_unused_seats_and_upcoming(): void
    {
        $this->travelTo('2026-11-23 10:00');
        $fin = Sector::factory()->create(['name' => 'Financeiro']);
        $ana = Employee::factory()->create(['sector_id' => $fin->id]);

        $office = License::factory()->create(['name' => 'Office', 'cost' => 400, 'billing' => 'mensal', 'seats' => 4, 'expires_at' => '2026-12-10']);
        LicenseAssignment::create(['license_id' => $office->id, 'employee_id' => $ana->id]);
        License::factory()->create(['name' => 'Antivírus', 'cost' => 1200, 'billing' => 'anual', 'seats' => null]);
        Contract::factory()->create(['name' => 'Link', 'monthly_value' => 300, 'starts_at' => '2026-01-01', 'ends_at' => '2027-01-31', 'auto_renew' => true, 'notice_days' => 60]);
        Contract::factory()->create(['name' => 'Antigo', 'monthly_value' => 999, 'starts_at' => '2025-01-01', 'ends_at' => '2026-01-01']);

        $c = ItCosts::summary();

        $this->assertSame(800.0, $c['monthly']);            // 400 + 1200/12 + 300 (o contrato encerrado não conta)
        $this->assertSame(9600.0, $c['yearly']);
        $this->assertSame(300.0, $c['unusedMonthly']);      // 3 das 4 vagas do Office sem uso
        $this->assertSame(100.0, $c['bySector']['Financeiro']);
        $this->assertSame(300.0, $c['bySector']['Empresa toda (contratos)']);
        // Link: último dia para cancelar = 31/01 − 60 dias = 02/12; Office vence em 10/12
        $this->assertSame(['Link', 'Office'], $c['upcoming']->pluck('name')->map(fn ($n) => Str::before($n, ' —'))->all());
        $this->assertSame('2026-12-02', $c['upcoming'][0]['date']->toDateString());

        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin)->get(route('admin.costs.index'))->assertOk()->assertSee('R$ 800,00');
        $this->actingAs(User::factory()->tecnico()->create())->get(route('admin.costs.index'))->assertForbidden();
    }
}
