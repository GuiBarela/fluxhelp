<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\TicketStatus;
use App\Models\Holiday;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Support\BrazilianHolidays;
use App\Support\BusinessCalendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BusinessHoursSlaTest extends TestCase
{
    use RefreshDatabase;

    private function calendar(array $holidays = []): BusinessCalendar
    {
        return new BusinessCalendar(true, [1, 2, 3, 4, 5], '08:00', '18:00', $holidays);
    }

    public function test_deadline_skips_nights_and_weekends(): void
    {
        $friday = Carbon::parse('2026-11-20 17:00'); // sexta

        $this->assertSame('2026-11-23 11:00', $this->calendar()->addMinutes($friday, 4 * 60)->format('Y-m-d H:i'));
        $this->assertSame('2026-11-23 09:00', $this->calendar()->addMinutes(Carbon::parse('2026-11-21 10:00'), 60)->format('Y-m-d H:i')); // aberto no sábado
        $this->assertSame('2026-11-20 09:00', $this->calendar()->addMinutes(Carbon::parse('2026-11-20 06:30'), 60)->format('Y-m-d H:i')); // antes do expediente
    }

    public function test_deadline_skips_holidays(): void
    {
        $calendar = $this->calendar(['2026-11-20']); // Consciência Negra (sexta)

        $this->assertSame('2026-11-23 10:00', $calendar->addMinutes(Carbon::parse('2026-11-19 17:00'), 3 * 60)->format('Y-m-d H:i'));
    }

    public function test_business_minutes_between_two_dates(): void
    {
        $this->assertSame(4 * 60, $this->calendar()->minutesBetween(Carbon::parse('2026-11-20 16:00'), Carbon::parse('2026-11-23 10:00')));
        $this->assertSame(0, $this->calendar()->minutesBetween(Carbon::parse('2026-11-21 09:00'), Carbon::parse('2026-11-22 20:00')));
    }

    public function test_round_the_clock_mode_when_business_hours_are_off(): void
    {
        $calendar = new BusinessCalendar(false);

        $this->assertSame('2026-11-20 21:00', $calendar->addMinutes(Carbon::parse('2026-11-20 17:00'), 4 * 60)->format('Y-m-d H:i'));
    }

    public function test_national_holidays_include_easter_based_dates(): void
    {
        $holidays = BrazilianHolidays::forYear(2026);

        $this->assertSame('Sexta-feira Santa', $holidays['2026-04-03']);
        $this->assertSame('Corpus Christi', $holidays['2026-06-04']);
        $this->assertSame('Carnaval (terça)', $holidays['2026-02-17']);
        $this->assertCount(13, $holidays);
    }

    public function test_new_ticket_deadline_uses_configured_business_hours(): void
    {
        $this->travelTo(Carbon::parse('2026-11-20 17:00')); // sexta 17h

        $ticket = Ticket::factory()->create(['priority' => 'urgente']); // 4h

        $this->assertSame('2026-11-23 11:00', $ticket->due_at->format('Y-m-d H:i'));
    }

    public function test_waiting_for_user_pauses_the_deadline(): void
    {
        $this->travelTo(Carbon::parse('2026-11-18 09:00')); // quarta
        $ticket = Ticket::factory()->create(['priority' => 'alta']); // 8h → 17h
        $this->assertSame('2026-11-18 17:00', $ticket->due_at->format('Y-m-d H:i'));

        $this->travelTo(Carbon::parse('2026-11-18 10:00'));
        $ticket->transitionTo(TicketStatus::AguardandoUsuario);
        $ticket->save();

        $this->travelTo(Carbon::parse('2026-11-18 20:00'));
        $this->assertFalse($ticket->fresh()->isOverdue()); // pausado não atrasa
        $this->assertSame(0, Ticket::overdue()->count());

        // Usuário respondeu na manhã seguinte: as 8h úteis pausadas (10h–18h) empurram o prazo.
        // Vencia quarta 17h → +8h úteis = quarta 17h–18h (1h) + quinta 8h–15h (7h).
        $this->travelTo(Carbon::parse('2026-11-19 08:00'));
        $ticket->transitionTo(TicketStatus::EmAndamento);
        $ticket->save();

        $this->assertSame(480, $ticket->sla_paused_minutes);
        $this->assertSame('2026-11-19 15:00', $ticket->due_at->format('Y-m-d H:i'));
    }

    public function test_settings_page_saves_hours_and_recalculates_open_tickets(): void
    {
        $this->travelTo(Carbon::parse('2026-11-18 09:00'));
        $admin = User::factory()->superAdmin()->create();
        $ticket = Ticket::factory()->create(['priority' => 'urgente']); // 13h

        $this->actingAs($admin)->put(route('admin.service-settings.update'), [
            'expediente_ativo' => '1', 'dias' => [1, 2, 3, 4, 5], 'inicio' => '09:00', 'fim' => '12:00',
            'aviso_minutos' => 30, 'fechar_apos_dias' => 5, 'escalar_atraso' => '0',
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertSame('12:00', Setting::get('expediente.fim'));
        $this->assertSame(5, Setting::get('automacao.fechar_apos_dias'));
        $this->assertSame('2026-11-19 10:00', $ticket->fresh()->due_at->format('Y-m-d H:i')); // 3h hoje + 1h amanhã
    }

    public function test_settings_are_validated(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create())->put(route('admin.service-settings.update'), [
            'dias' => [], 'inicio' => '18:00', 'fim' => '08:00', 'aviso_minutos' => 30, 'fechar_apos_dias' => 3,
        ])->assertSessionHasErrors(['dias' => 'Marque pelo menos um dia de expediente.', 'fim' => 'O fim do expediente deve ser depois do início.']);
    }

    public function test_holidays_can_be_added_imported_and_removed(): void
    {
        $user = User::factory()->withPermissions([Permission::ServiceSettings])->create();

        $this->actingAs($user)->post(route('admin.service-settings.holidays.store'), ['date' => '2026-01-25', 'name' => 'Aniversário de SP'])->assertRedirect();
        $this->actingAs($user)->post(route('admin.service-settings.holidays.national'), ['year' => 2026])->assertSessionHas('status', '13 feriado(s) nacional(is) de 2026 cadastrado(s).');
        $this->actingAs($user)->post(route('admin.service-settings.holidays.national'), ['year' => 2026])->assertSessionHas('status', '0 feriado(s) nacional(is) de 2026 cadastrado(s).');
        $this->assertSame(14, Holiday::count());

        $holiday = Holiday::whereDate('date', '2026-01-25')->firstOrFail();
        $this->actingAs($user)->delete(route('admin.service-settings.holidays.destroy', $holiday))->assertRedirect();
        $this->assertModelMissing($holiday);
    }

    public function test_only_people_allowed_to_configure_see_the_settings(): void
    {
        $this->actingAs(User::factory()->tecnico()->create())->get(route('admin.service-settings.index'))->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.service-settings.index'))->assertOk()->assertSee('Feriados');
    }
}
