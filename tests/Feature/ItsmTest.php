<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Asset;
use App\Models\ChangeRequest;
use App\Models\Employee;
use App\Models\Problem;
use App\Models\StatusNotice;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\MonthlyReportNotification;
use App\Notifications\TicketNotification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Gestão de TI: equipamento do chamado, mesclar duplicados, painel de SLA, satisfação,
 * relatório mensal, problemas, mudanças e avisos de status.
 */
class ItsmTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function asset(array $attributes = []): Asset
    {
        static $n = 0;
        $n++;

        return Asset::create($attributes + ['tag' => "NB-{$n}", 'name' => 'Notebook Dell', 'type' => 'notebook', 'status' => 'em_uso']);
    }

    private function managePayload(Ticket $ticket, array $changes = []): array
    {
        return $changes + [
            'status' => $ticket->status->value,
            'priority' => $ticket->priority->value,
            'category_id' => $ticket->category_id,
            'assignee_id' => $ticket->assignee_id,
        ];
    }

    // ---- Chamado ↔ equipamento ------------------------------------------

    public function test_staff_links_a_ticket_to_an_asset_and_the_asset_shows_its_tickets(): void
    {
        $tech = User::factory()->tecnico()->create();
        $requester = User::factory()->create(['name' => 'Maria Souza']);
        $employee = Employee::factory()->create(['user_id' => $requester->id]);
        $asset = $this->asset(['employee_id' => $employee->id, 'tag' => 'NB-0042']);
        $ticket = Ticket::factory()->create(['requester_id' => $requester->id, 'title' => 'Tela piscando']);

        // O equipamento do solicitante aparece primeiro na lista
        $this->actingAs($tech)->get(route('tickets.show', $ticket))->assertOk()->assertSee('Com Maria');

        $this->actingAs($tech)->patch(route('tickets.update', $ticket), $this->managePayload($ticket, ['asset_id' => $asset->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame($asset->id, $ticket->fresh()->asset_id);
        $this->assertTrue($ticket->events()->where('description', 'Equipamento vinculado: NB-0042 Notebook Dell')->exists());
        $this->assertTrue($asset->events()->where('description', 'like', "%{$ticket->number}%")->exists());

        $this->actingAs($tech)->get(route('assets.show', $asset))->assertOk()
            ->assertSee('Chamados deste equipamento')->assertSee('Tela piscando');
    }

    public function test_saving_the_manage_form_without_the_asset_field_keeps_the_asset(): void
    {
        $tech = User::factory()->tecnico()->create();
        $asset = $this->asset();
        $ticket = Ticket::factory()->create(['asset_id' => $asset->id]);

        $this->actingAs($tech)->patch(route('tickets.update', $ticket), $this->managePayload($ticket, ['priority' => 'alta']))
            ->assertSessionHasNoErrors();

        $this->assertSame($asset->id, $ticket->fresh()->asset_id);
    }

    // ---- Mesclar duplicados -----------------------------------------------

    public function test_duplicate_is_merged_into_the_main_ticket(): void
    {
        $tech = User::factory()->tecnico()->create();
        $ana = User::factory()->create(['name' => 'Ana']);
        $bia = User::factory()->create();
        $main = Ticket::factory()->create(['title' => 'Internet caiu']);
        $duplicate = Ticket::factory()->create(['requester_id' => $ana->id, 'title' => 'Sem internet', 'description' => 'Nada abre aqui']);
        $duplicate->watchers()->attach($bia->id);

        $this->actingAs($tech)->post(route('tickets.merge', $duplicate), ['target' => '#'.str_pad($main->id, 5, '0', STR_PAD_LEFT)])
            ->assertRedirect(route('tickets.show', $main));

        $duplicate->refresh();
        $this->assertSame(TicketStatus::Fechado, $duplicate->status);
        $this->assertSame($main->id, $duplicate->merged_into_id);
        $this->assertEqualsCanonicalizing([$ana->id, $bia->id], $main->watchers()->pluck('users.id')->all());

        $note = $main->replies()->latest('id')->first();
        $this->assertTrue($note->is_internal);
        $this->assertStringContainsString('Nada abre aqui', $note->body);

        Notification::assertSentTo($ana, TicketNotification::class, fn ($n) => $n->kind === 'mesclado' && $n->ticket->is($main));

        // Quem abriu o duplicado agora vê o principal e a faixa de aviso no duplicado
        $this->actingAs($ana)->get(route('tickets.show', $main))->assertOk();
        $this->actingAs($ana)->get(route('tickets.show', $duplicate))->assertOk()->assertSee('foi unido ao');
    }

    public function test_merge_refuses_invalid_targets(): void
    {
        $tech = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create();
        $closed = Ticket::factory()->status(TicketStatus::Fechado)->create();

        foreach ([(string) $ticket->id, (string) $closed->id, '999999'] as $target) {
            $this->actingAs($tech)->post(route('tickets.merge', $ticket), ['target' => $target])->assertSessionHasErrors('target');
        }

        $this->assertNull($ticket->fresh()->merged_into_id);
        $this->assertSame(TicketStatus::Aberto, $ticket->fresh()->status);
    }

    public function test_requester_cannot_merge(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $user->id]);
        $other = Ticket::factory()->create();

        $this->actingAs($user)->post(route('tickets.merge', $ticket), ['target' => (string) $other->id])->assertForbidden();
    }

    // ---- Painel de SLA ----------------------------------------------------

    public function test_sla_board_lists_overdue_and_at_risk_tickets(): void
    {
        $this->travelTo('2026-11-19 10:00');
        $tech = User::factory()->tecnico()->create();
        Ticket::factory()->create(['title' => 'Já venceu', 'due_at' => now()->subHour()]);
        Ticket::factory()->create(['title' => 'Vence logo', 'due_at' => now()->addHour()]);
        Ticket::factory()->create(['title' => 'Com folga', 'due_at' => now()->addDays(2)]);
        Ticket::factory()->create(['title' => 'Pausado', 'due_at' => now()->subHour(), 'sla_paused_at' => now()->subHours(2), 'status' => TicketStatus::AguardandoUsuario]);

        $response = $this->actingAs($tech)->get(route('sla.index'))->assertOk();

        $this->assertSame(['Já venceu'], $response->viewData('overdue')->pluck('title')->all());
        $this->assertSame(['Vence logo'], $response->viewData('atRisk')->pluck('title')->all());
        $this->assertSame(['overdue' => 1, 'noFirstResponse' => 0, 'atRisk' => 1, 'paused' => 1, 'onTrack' => 1], $response->viewData('counts'));

        // Filtro equivalente na lista de chamados
        $this->actingAs($tech)->get(route('tickets.index', ['status' => 'em_risco']))->assertSee('Vence logo')->assertDontSee('Com folga');
    }

    public function test_sla_board_is_for_the_team_or_management(): void
    {
        $this->actingAs(User::factory()->create())->get(route('sla.index'))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions([Permission::Reports])->create())->get(route('sla.index'))->assertOk();
    }

    // ---- Satisfação e equipamentos no relatório -------------------------

    public function test_report_shows_satisfaction_and_assets_with_most_tickets(): void
    {
        $this->travelTo('2026-11-18 12:00');
        $admin = User::factory()->admin()->create();
        $ana = User::factory()->tecnico()->create(['name' => 'Ana Técnica']);
        $asset = $this->asset(['tag' => 'PC-07', 'name' => 'Desktop Recepção']);

        foreach ([5, 4, 2] as $i => $rating) {
            Ticket::factory()->status(TicketStatus::Fechado)->create([
                'assignee_id' => $ana->id, 'rating' => $rating, 'rated_at' => "2026-11-1{$i} 10:00",
                'closed_at' => "2026-11-1{$i} 10:00", 'asset_id' => $asset->id, 'created_at' => "2026-11-1{$i} 08:00",
                'rating_comment' => $rating === 2 ? 'Demorou demais' : null,
            ]);
        }
        Ticket::factory()->status(TicketStatus::Fechado)->create(['closed_at' => '2026-11-12 10:00']); // fechado sem nota

        $response = $this->actingAs($admin)->get(route('admin.reports.index', ['de' => '2026-11-01', 'ate' => '2026-11-18']))->assertOk();

        $sat = $response->viewData('satisfaction');
        $this->assertSame(3, $sat['rated']);
        $this->assertSame(66.7, $sat['csat']);
        $this->assertSame(75.0, $sat['responseRate']);
        $this->assertSame([5 => 1, 4 => 1, 3 => 0, 2 => 1, 1 => 0], $sat['distribution']);
        $this->assertSame(['ratings' => 3, 'avg' => 3.7, 'csat' => 66.7], $sat['byTechnician']['Ana Técnica']);
        $this->assertCount(1, $sat['negatives']);

        $this->assertSame(3, $response->viewData('topAssets')->first()['total']);
        $response->assertSee('Demorou demais')->assertSee('PC-07 Desktop Recepção');
    }

    // ---- Relatório mensal por e-mail ------------------------------------

    public function test_monthly_report_goes_to_people_with_report_access(): void
    {
        $this->travelTo('2026-12-01 08:00');
        $admin = User::factory()->admin()->create();
        $manager = User::factory()->withPermissions([Permission::Reports])->create();
        $tech = User::factory()->tecnico()->create();
        Ticket::factory()->create([
            'assignee_id' => $tech->id, 'priority' => TicketPriority::Alta, 'status' => TicketStatus::Fechado,
            'created_at' => '2026-11-10 08:00', 'due_at' => '2026-11-10 16:00', 'resolved_at' => '2026-11-10 10:00',
        ]);

        $this->artisan('relatorio:mensal')->assertSuccessful();

        Notification::assertSentTo([$admin, $manager], MonthlyReportNotification::class, function ($n) use ($admin) {
            $mail = $n->toMail($admin);
            $this->assertSame('Fluxhelp: relatório de atendimento de Novembro/2026', $mail->subject);
            $this->assertSame(1, $n->report['summary']['resolved']);
            $this->assertStringContainsString('de=2026-11-01', $mail->actionUrl);

            return true;
        });
        Notification::assertNotSentTo($tech, MonthlyReportNotification::class);
    }

    public function test_monthly_report_is_scheduled_on_the_first_day(): void
    {
        $events = collect(app(Schedule::class)->events());

        $this->assertTrue($events->contains(fn ($e) => str_contains((string) $e->command, 'relatorio:mensal') && $e->expression === '0 8 1 * *'));
    }

    // ---- Problemas --------------------------------------------------------

    public function test_problem_created_from_a_ticket_and_resolved_resolves_linked_tickets(): void
    {
        $tech = User::factory()->tecnico()->create();
        $first = Ticket::factory()->create(['title' => 'Internet lenta']);
        $second = Ticket::factory()->create();
        $alreadyClosed = Ticket::factory()->status(TicketStatus::Fechado)->create();

        $this->actingAs($tech)->get(route('problems.create', ['chamado' => $first->id]))->assertOk()->assertSee('Internet lenta');

        $this->actingAs($tech)->post(route('problems.store'), [
            'title' => 'Link principal instável', 'description' => 'Vários chamados de lentidão', 'status' => 'investigando', 'from_ticket' => $first->id,
        ])->assertSessionHasNoErrors();

        $problem = Problem::firstOrFail();
        $this->assertSame($problem->id, $first->fresh()->problem_id);

        $this->actingAs($tech)->post(route('problems.tickets.attach', $problem), ['ticket' => (string) $second->id])->assertSessionHasNoErrors();
        $this->actingAs($tech)->post(route('problems.tickets.attach', $problem), ['ticket' => (string) $alreadyClosed->id]);

        // Resolver exige descrever a solução
        $payload = ['title' => $problem->title, 'description' => $problem->description, 'status' => 'resolvido', 'resolve_tickets' => '1'];
        $this->actingAs($tech)->put(route('problems.update', $problem), $payload)->assertSessionHasErrors('solution');

        $this->actingAs($tech)->put(route('problems.update', $problem), $payload + ['solution' => 'Operadora trocou o equipamento'])
            ->assertSessionHasNoErrors();

        $this->assertNotNull($problem->fresh()->resolved_at);
        foreach ([$first, $second] as $ticket) {
            $ticket->refresh();
            $this->assertSame(TicketStatus::Resolvido, $ticket->status);
            $this->assertStringContainsString('Operadora trocou o equipamento', $ticket->replies()->latest('id')->first()->body);
        }
        $this->assertSame(TicketStatus::Fechado, $alreadyClosed->fresh()->status);
    }

    public function test_problems_are_for_the_team(): void
    {
        $this->actingAs(User::factory()->create())->get(route('problems.index'))->assertForbidden();
    }

    // ---- Mudanças ---------------------------------------------------------

    private function changePayload(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Troca do firewall', 'description' => 'Substituir o firewall da matriz', 'risk' => 'medio',
            'impact' => 'Internet fora por 30 minutos', 'scheduled_start' => '2026-11-22 08:00', 'scheduled_end' => '2026-11-22 12:00',
        ];
    }

    public function test_change_needs_an_admin_to_approve_and_can_publish_a_maintenance_notice(): void
    {
        $this->travelTo('2026-11-19 10:00');
        $tech = User::factory()->tecnico()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($tech)->post(route('changes.store'), $this->changePayload(['risk' => 'alto']))->assertSessionHasErrors('rollback_plan');
        $this->actingAs($tech)->post(route('changes.store'), $this->changePayload())->assertSessionHasNoErrors();
        $change = ChangeRequest::firstOrFail();
        $this->assertSame('planejada', $change->status);

        $this->actingAs($tech)->post(route('changes.transition', $change), ['status' => 'aprovada'])->assertForbidden();
        $this->actingAs($admin)->post(route('changes.transition', $change), ['status' => 'aprovada']);
        $this->assertSame($admin->id, $change->fresh()->approved_by);

        // Pular etapas não pode
        $this->actingAs($tech)->post(route('changes.transition', $change), ['status' => 'concluida'])->assertSessionHas('error');

        // Aviso: aparece 24h antes da janela e some no fim
        $this->actingAs($tech)->post(route('changes.announce', $change));
        $notice = StatusNotice::firstOrFail();
        $this->assertSame('2026-11-21 08:00', $notice->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2026-11-22 12:00', $notice->ends_at->format('Y-m-d H:i'));
        $this->assertSame('Internet fora por 30 minutos', $notice->message);

        // Mudou a janela de uma mudança aprovada: volta para aprovação
        $this->actingAs($tech)->put(route('changes.update', $change), $this->changePayload(['scheduled_start' => '2026-11-23 08:00', 'scheduled_end' => '2026-11-23 10:00']));
        $this->assertSame('planejada', $change->fresh()->status);
        $this->assertNull($change->fresh()->approved_by);

        $this->actingAs($admin)->post(route('changes.transition', $change), ['status' => 'aprovada']);
        $this->actingAs($tech)->post(route('changes.transition', $change), ['status' => 'em_execucao']);
        $this->actingAs($tech)->post(route('changes.transition', $change), ['status' => 'concluida', 'result_notes' => 'Tudo certo']);

        $change->refresh();
        $this->assertSame('concluida', $change->status);
        $this->assertSame('Tudo certo', $change->result_notes);
        $this->assertNotNull($notice->fresh()->resolved_at); // encerrar a mudança tira o aviso do ar
    }

    public function test_all_new_pages_render(): void
    {
        $admin = User::factory()->admin()->create();
        $problem = Problem::create(['title' => 'Link instável', 'description' => 'x', 'created_by' => $admin->id]);
        Ticket::factory()->create(['problem_id' => $problem->id]);
        $change = ChangeRequest::create(['title' => 'Firewall', 'description' => 'x', 'scheduled_start' => now()->addDay(), 'problem_id' => $problem->id, 'created_by' => $admin->id]);
        $notice = StatusNotice::create(['title' => 'Aviso', 'level' => 'informativo']);

        foreach ([
            route('problems.index'), route('problems.index', ['status' => 'todos']), route('problems.create'),
            route('problems.show', $problem), route('problems.edit', $problem),
            route('changes.index'), route('changes.create', ['problema' => $problem->id]), route('changes.show', $change), route('changes.edit', $change),
            route('notices.index'), route('notices.create'), route('notices.edit', $notice),
            route('sla.index'), route('admin.reports.index'),
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    // ---- Avisos de status -------------------------------------------------

    public function test_current_notices_appear_for_everyone(): void
    {
        $this->travelTo('2026-11-19 10:00');
        $tech = User::factory()->tecnico()->create();
        $user = User::factory()->create();

        $this->actingAs($tech)->post(route('notices.store'), [
            'title' => 'E-mail fora do ar', 'message' => 'Já estamos resolvendo', 'level' => 'incidente',
        ])->assertSessionHasNoErrors();
        StatusNotice::create(['title' => 'Manutenção sábado', 'level' => 'manutencao', 'starts_at' => now()->addDay()]);
        StatusNotice::create(['title' => 'Aviso antigo', 'level' => 'informativo', 'resolved_at' => now()->subHour()]);

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee('E-mail fora do ar')->assertSee('Já estamos resolvendo')
            ->assertDontSee('Manutenção sábado')->assertDontSee('Aviso antigo');

        $notice = StatusNotice::where('title', 'E-mail fora do ar')->firstOrFail();
        $this->actingAs($tech)->post(route('notices.resolve', $notice));
        $this->actingAs($user)->get(route('dashboard'))->assertDontSee('E-mail fora do ar');

        $this->actingAs($user)->get(route('notices.index'))->assertForbidden();
    }
}
