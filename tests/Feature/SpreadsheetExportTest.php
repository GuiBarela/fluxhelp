<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Employee;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SpreadsheetExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_ticket_export_uses_the_screen_filters_and_visibility(): void
    {
        $user = User::factory()->create();
        Ticket::factory()->create(['requester_id' => $user->id, 'title' => 'Impressora travando']);
        Ticket::factory()->status(TicketStatus::Fechado)->create(['requester_id' => $user->id, 'title' => 'Chamado antigo']);
        Ticket::factory()->create(['title' => 'Chamado de outra pessoa']);

        $response = $this->actingAs($user)->get(route('tickets.export', ['format' => 'csv', 'status' => 'ativos']));

        $response->assertOk()->assertDownload('chamados-'.now()->format('Y-m-d').'.csv');
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Número;Título;Status', $csv);
        $this->assertStringContainsString('Impressora travando', $csv);
        $this->assertStringNotContainsString('Chamado antigo', $csv);
        $this->assertStringNotContainsString('Chamado de outra pessoa', $csv);
    }

    public function test_xlsx_export_downloads_a_spreadsheet(): void
    {
        $tech = User::factory()->tecnico()->create();
        Ticket::factory()->create();

        $response = $this->actingAs($tech)->get(route('tickets.export', ['format' => 'xlsx']));

        $response->assertOk()->assertDownload('chamados-'.now()->format('Y-m-d').'.xlsx');
        $this->assertStringStartsWith('PK', $response->streamedContent()); // .xlsx é um zip
    }

    public function test_unknown_format_is_not_found(): void
    {
        $this->actingAs(User::factory()->create())->get(route('tickets.export', ['format' => 'pdf']))->assertNotFound();
    }

    public function test_inventory_export_is_it_only(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('assets.export', ['format' => 'csv']))->assertForbidden();
        $this->actingAs($user)->get(route('stock.export', ['format' => 'csv']))->assertForbidden();
        $this->actingAs(User::factory()->tecnico()->create())->get(route('assets.export', ['format' => 'csv']))->assertOk();
    }

    public function test_employee_export_hides_inactive_people_from_regular_users(): void
    {
        Employee::factory()->create(['name' => 'Maria Ativa', 'active' => true]);
        Employee::factory()->create(['name' => 'João Desligado', 'active' => false]);

        $csv = $this->actingAs(User::factory()->create())
            ->get(route('employees.export', ['format' => 'csv', 'inativos' => 1]))
            ->streamedContent();

        $this->assertStringContainsString('Maria Ativa', $csv);
        $this->assertStringNotContainsString('João Desligado', $csv);
        $this->assertStringNotContainsString('Situação', $csv);

        $csv = $this->actingAs(User::factory()->admin()->create())
            ->get(route('employees.export', ['format' => 'csv', 'inativos' => 1]))
            ->streamedContent();

        $this->assertStringContainsString('"João Desligado";', $csv);
        $this->assertStringContainsString('Inativo', $csv);
    }
}
