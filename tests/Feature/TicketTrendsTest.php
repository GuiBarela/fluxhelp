<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use App\Support\TicketTrends;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TicketTrendsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-18 10:00');
    }

    /** Chamado resolvido com datas fixas (criação, prazo e solução). */
    private function resolvedTicket(string $created, string $resolved, string $due, array $attributes = []): Ticket
    {
        $ticket = Ticket::factory()->create($attributes);
        $ticket->forceFill([
            'created_at' => Carbon::parse($created),
            'due_at' => Carbon::parse($due),
            'resolved_at' => Carbon::parse($resolved),
        ])->saveQuietly();

        return $ticket;
    }

    public function test_monthly_trends_count_sla_and_average_time_per_month(): void
    {
        // Novembro: um no prazo (2 h) e um atrasado (6 h) → 50% e média de 4 h.
        $this->resolvedTicket('2026-11-03 08:00', '2026-11-03 10:00', '2026-11-03 12:00');
        $this->resolvedTicket('2026-11-04 08:00', '2026-11-04 14:00', '2026-11-04 12:00');
        // Outubro: só abertos, nenhum resolvido.
        Ticket::factory()->create()->forceFill(['created_at' => Carbon::parse('2026-10-10')])->saveQuietly();

        $months = TicketTrends::monthly(3)->keyBy('month');

        $this->assertSame(['2026-09', '2026-10', '2026-11'], $months->keys()->all());
        $this->assertSame(['opened' => 2, 'resolved' => 2, 'slaRate' => 50.0, 'avgHours' => 4.0],
            collect($months['2026-11'])->only(['opened', 'resolved', 'slaRate', 'avgHours'])->all());
        $this->assertSame(1, $months['2026-10']['opened']);
        $this->assertNull($months['2026-10']['slaRate']); // sem resolvidos = sem dado, não 0%
        $this->assertNull($months['2026-10']['avgHours']);
    }

    public function test_category_ranking_groups_the_rest_as_others(): void
    {
        $names = ['Impressora' => 4, 'Acesso' => 3, 'Rede' => 2, 'Telefone' => 1];
        foreach ($names as $name => $count) {
            Ticket::factory()->count($count)->create(['category_id' => Category::factory()->create(['name' => $name])->id]);
        }

        $ranking = TicketTrends::categoryRanking(now()->startOfMonth(), now()->endOfDay(), limit: 2);

        $this->assertSame(['Impressora' => 4, 'Acesso' => 3, 'Outras' => 3], $ranking->all());
    }

    public function test_report_and_dashboard_show_the_charts_to_report_viewers(): void
    {
        $this->resolvedTicket('2026-11-03 08:00', '2026-11-03 10:00', '2026-11-03 12:00',
            ['category_id' => Category::factory()->create(['name' => 'Impressora'])->id]);
        $manager = User::factory()->admin()->create();

        $this->actingAs($manager)->get(route('admin.reports.index'))->assertOk()
            ->assertSee('Resolvidos dentro do prazo')->assertSee('Meta 90%')
            ->assertSee('Categorias com mais chamados')->assertSee('Impressora');

        $this->actingAs($manager)->get(route('dashboard'))->assertOk()
            ->assertSee('Chamados nos últimos 6 meses')->assertSee('100%');
    }

    public function test_dashboard_hides_the_charts_without_report_access(): void
    {
        $tech = User::factory()->withPermissions([Permission::TicketsAttend])->create();

        $this->actingAs($tech)->get(route('dashboard'))->assertOk()->assertDontSee('Chamados nos últimos 6 meses');
    }
}
