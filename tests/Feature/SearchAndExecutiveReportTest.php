<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Asset;
use App\Models\CompanyDeadline;
use App\Models\Employee;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\ExecutiveReportNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Busca geral (Ctrl+K) e relatório mensal da diretoria em PDF. */
class SearchAndExecutiveReportTest extends TestCase
{
    use RefreshDatabase;

    private function search(User $user, string $q): array
    {
        $groups = $this->actingAs($user)->getJson(route('search', ['q' => $q]))->assertOk()->json('groups');

        return collect($groups)->mapWithKeys(fn ($g) => [$g['group'] => collect($g['items'])->pluck('title')->all()])->all();
    }

    public function test_search_finds_tickets_by_number_and_title_only_where_the_user_can_see(): void
    {
        $maria = User::factory()->create();
        $mine = Ticket::factory()->create(['requester_id' => $maria->id, 'title' => 'Impressora travando']);
        Ticket::factory()->create(['title' => 'Impressora do RH']); // de outra pessoa

        $results = $this->search($maria, 'impressora');
        $this->assertSame(["{$mine->number} · Impressora travando"], $results['Chamados']);

        $this->assertSame(["{$mine->number} · Impressora travando"], $this->search($maria, $mine->number)['Chamados']);

        // A equipe de TI vê os dois
        $this->assertCount(2, $this->search(User::factory()->tecnico()->create(), 'impressora')['Chamados']);
    }

    public function test_search_respects_permissions_for_pages_assets_and_deadlines(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->admin()->create();
        Employee::factory()->create(['name' => 'Joana Ramal', 'extension' => '2155']);
        Asset::create(['tag' => 'NB-0099', 'name' => 'Notebook Joana', 'type' => 'notebook']);
        CompanyDeadline::factory()->create(['name' => 'Seguro da Joana']);

        $forUser = $this->search($user, 'joana');
        $this->assertSame(['Joana Ramal'], $forUser['Pessoas e ramais']);
        $this->assertArrayNotHasKey('Equipamentos', $forUser);
        $this->assertArrayNotHasKey('Vencimentos da empresa', $forUser);

        $forAdmin = $this->search($admin, 'joana');
        $this->assertSame(['NB-0099 Notebook Joana'], $forAdmin['Equipamentos']);
        $this->assertSame(['Seguro da Joana'], $forAdmin['Vencimentos da empresa']);

        // Páginas do menu: só as que a pessoa enxerga
        $this->assertArrayNotHasKey('Páginas', $this->search($user, 'custos'));
        $this->assertSame(['Custos de TI'], $this->search($admin, 'custos')['Páginas']);

        // Ramal também é buscável
        $this->assertSame(['Joana Ramal'], $this->search($user, '2155')['Pessoas e ramais']);
    }

    public function test_search_page_and_palette_render(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('abrir-busca', false)->assertSee('Buscar…');
        $this->actingAs($user)->get(route('search', ['q' => 'x']))->assertOk()->assertSee('pelo menos 2 letras');
        $this->assertSame([], $this->actingAs($user)->getJson(route('search', ['q' => 'a']))->json('groups'));
    }

    public function test_executive_pdf_download_needs_permission(): void
    {
        $director = User::factory()->withPermissions([Permission::Executive])->create();
        Ticket::factory()->count(2)->create();

        $this->actingAs(User::factory()->create())->get(route('executive.pdf'))->assertForbidden();

        $response = $this->actingAs($director)->get(route('executive.pdf', ['mes' => now()->format('Y-m')]))->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_monthly_report_goes_to_directors_with_the_pdf_attached(): void
    {
        Notification::fake();
        $director = User::factory()->withPermissions([Permission::Executive])->create();
        $other = User::factory()->create();

        $this->artisan('diretoria:relatorio-mensal')->assertSuccessful();
        $this->artisan('diretoria:relatorio-mensal', ['--mes' => '2026-13'])->assertFailed();

        $lastMonth = now()->subMonthNoOverflow()->format('Y-m');
        Notification::assertSentTo($director, ExecutiveReportNotification::class, fn ($n) => $n->month === $lastMonth);
        Notification::assertNotSentTo($other, ExecutiveReportNotification::class);

        $mail = (new ExecutiveReportNotification($lastMonth))->toMail($director);
        $this->assertCount(1, $mail->rawAttachments);
        $this->assertSame("painel-diretoria-{$lastMonth}.pdf", $mail->rawAttachments[0]['name']);
        $this->assertStringStartsWith('%PDF', $mail->rawAttachments[0]['data']);
    }
}
