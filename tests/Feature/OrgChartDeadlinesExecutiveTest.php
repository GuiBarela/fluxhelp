<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\CompanyDeadline;
use App\Models\Employee;
use App\Models\EmployeeProcess;
use App\Models\Sector;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\CompanyDeadlineNotification;
use App\Services\Import\EmployeeImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Ramais e organograma, vencimentos da empresa e painel da diretoria. */
class OrgChartDeadlinesExecutiveTest extends TestCase
{
    use RefreshDatabase;

    // ---- Ramais e organograma ---------------------------------------------

    public function test_extension_list_groups_by_sector_and_skips_people_without_extension(): void
    {
        $user = User::factory()->create();
        $fin = Sector::factory()->create(['name' => 'Financeiro']);
        Employee::factory()->create(['name' => 'Ana Ramal', 'extension' => '2101', 'sector_id' => $fin->id]);
        Employee::factory()->create(['name' => 'Bia Semramal', 'extension' => null]);
        Employee::factory()->create(['name' => 'Caio Inativo', 'extension' => '2102', 'active' => false]);

        $this->actingAs($user)->get(route('employees.extensions'))->assertOk()
            ->assertSee('Financeiro')->assertSee('Ana Ramal')->assertSee('2101')
            ->assertDontSee('Bia Semramal')->assertDontSee('Caio Inativo');
    }

    public function test_org_chart_shows_hierarchy_and_falls_back_to_sectors(): void
    {
        $user = User::factory()->create();
        $boss = Employee::factory()->create(['name' => 'Diretora Geral']);

        // Sem gestores preenchidos: visão por setor e a dica de como montar
        $this->actingAs($user)->get(route('employees.org-chart'))->assertOk()->assertSee('gestor imediato');

        Employee::factory()->create(['name' => 'Gerente Fin', 'manager_id' => $boss->id]);
        $this->actingAs($user)->get(route('employees.org-chart'))->assertOk()
            ->assertSeeInOrder(['Diretora Geral', 'Gerente Fin']);
    }

    public function test_manager_cannot_create_a_cycle(): void
    {
        $hr = User::factory()->rh()->create();
        $a = Employee::factory()->create(['name' => 'A']);
        $b = Employee::factory()->create(['name' => 'B', 'manager_id' => $a->id]);

        $this->actingAs($hr)->put(route('employees.update', $a), ['name' => 'A', 'manager_id' => $b->id, 'active' => '1'])
            ->assertSessionHasErrors('manager_id');
        $this->actingAs($hr)->put(route('employees.update', $b), ['name' => 'B', 'manager_id' => $b->id, 'active' => '1'])
            ->assertSessionHasErrors('manager_id');
        $this->assertNull($a->fresh()->manager_id);
    }

    public function test_import_links_managers_by_email_or_name(): void
    {
        $result = app(EmployeeImporter::class)->import([
            ['line' => 2, 'data' => ['nome' => 'João Lima', 'email' => 'joao@x.test', 'gestor' => 'maria@x.test']],
            ['line' => 3, 'data' => ['nome' => 'Maria Souza', 'email' => 'maria@x.test', 'gestor' => '']],
            ['line' => 4, 'data' => ['nome' => 'Pedro', 'email' => '', 'gestor' => 'Maria Souza']],
            ['line' => 5, 'data' => ['nome' => 'Zé', 'email' => '', 'gestor' => 'Fulano Inexistente']],
        ], updateExisting: false, createSectors: false);

        $this->assertFalse($result->failed());
        $maria = Employee::where('email', 'maria@x.test')->first();
        $this->assertSame($maria->id, Employee::where('email', 'joao@x.test')->value('manager_id'));
        $this->assertSame($maria->id, Employee::where('name', 'Pedro')->value('manager_id'));
        $this->assertNull(Employee::where('name', 'Zé')->value('manager_id'));
        $this->assertArrayHasKey(5, $result->warnings);
    }

    // ---- Vencimentos da empresa -------------------------------------------

    public function test_manager_registers_renews_and_downloads_a_deadline(): void
    {
        Storage::fake('local');
        $admin = User::factory()->withPermissions([Permission::Deadlines])->create();

        $this->actingAs($admin)->post(route('deadlines.store'), [
            'name' => 'AVCB matriz', 'kind' => 'avcb', 'issuer' => 'Corpo de Bombeiros', 'expires_at' => today()->addDays(20)->format('Y-m-d'),
            'notice_days' => 90, 'renew_months' => 36, 'cost' => '1200', 'cost_period' => 'unico',
            'document' => UploadedFile::fake()->create('avcb.pdf', 100, 'application/pdf'),
        ])->assertRedirect(route('deadlines.index'));

        $deadline = CompanyDeadline::firstOrFail();
        $this->assertSame('avisar', $deadline->situation());
        $this->assertSame('avcb.pdf', $deadline->document_name);
        $this->actingAs($admin)->get(route('deadlines.document', $deadline))->assertOk();
        $this->actingAs($admin)->get(route('deadlines.index'))->assertOk()->assertSee('AVCB matriz')->assertSee('Vence em 20 dias');

        $this->actingAs($admin)->post(route('deadlines.renew', $deadline), ['expires_at' => today()->addYears(3)->format('Y-m-d')])
            ->assertSessionHasNoErrors();
        $this->assertSame('em_dia', $deadline->fresh()->situation());
        $this->assertNotNull($deadline->fresh()->renewed_at);
    }

    public function test_responsible_sees_only_own_items_and_others_are_blocked(): void
    {
        $owner = User::factory()->create();
        $mine = CompanyDeadline::factory()->create(['name' => 'Seguro predial', 'responsible_id' => $owner->id]);
        $other = CompanyDeadline::factory()->create(['name' => 'Aluguel sede']);

        $this->actingAs($owner)->get(route('deadlines.index'))->assertOk()->assertSee('Seguro predial')->assertDontSee('Aluguel sede');
        $this->actingAs($owner)->get(route('deadlines.edit', $mine))->assertOk();
        $this->actingAs($owner)->get(route('deadlines.edit', $other))->assertForbidden();
        $this->actingAs($owner)->get(route('deadlines.create'))->assertForbidden();

        $this->actingAs(User::factory()->create())->get(route('deadlines.index'))->assertForbidden();
    }

    public function test_daily_alert_goes_to_managers_and_responsible_on_milestones(): void
    {
        Notification::fake();
        $manager = User::factory()->withPermissions([Permission::Deadlines])->create();
        $owner = User::factory()->create();

        $inNotice = CompanyDeadline::factory()->expiresIn(60)->create(['notice_days' => 60, 'responsible_id' => $owner->id]); // 1º dia do aviso
        $week = CompanyDeadline::factory()->expiresIn(7)->create();                                                         // marco de 7 dias
        CompanyDeadline::factory()->expiresIn(8)->create();                                                                  // fora dos marcos
        $overdue = CompanyDeadline::factory()->expiresIn(-14)->create();                                                     // vencido há 2 semanas
        CompanyDeadline::factory()->expiresIn(7)->create(['active' => false]);                                               // encerrado

        $this->artisan('empresa:alertas-vencimento')->assertSuccessful();

        Notification::assertSentTo($manager, CompanyDeadlineNotification::class,
            fn ($n) => $n->items->pluck('id')->sort()->values()->all() === collect([$inNotice->id, $week->id, $overdue->id])->sort()->values()->all());
        Notification::assertSentTo($owner, CompanyDeadlineNotification::class, fn ($n) => $n->items->pluck('id')->all() === [$inNotice->id]);
    }

    // ---- Painel da diretoria ----------------------------------------------

    public function test_executive_dashboard_needs_permission_and_shows_the_numbers(): void
    {
        $director = User::factory()->withPermissions([Permission::Executive])->create();
        $sector = Sector::factory()->create(['name' => 'Comercial']);
        Employee::factory()->count(3)->create(['sector_id' => $sector->id]);
        Ticket::factory()->count(2)->create();
        EmployeeProcess::create(['type' => 'admissao', 'person_name' => 'Nova Pessoa', 'effective_date' => today()->addDays(5), 'status' => 'aberto']);
        CompanyDeadline::factory()->expiresIn(-3)->create(['name' => 'Certificado e-CNPJ', 'cost' => 240, 'cost_period' => 'anual']);

        $this->actingAs(User::factory()->create())->get(route('executive.index'))->assertForbidden();

        $this->actingAs($director)->get(route('executive.index'))->assertOk()
            ->assertSee('Painel da diretoria')
            ->assertSee('Comercial')
            ->assertSee('Nova Pessoa')
            ->assertSee('Certificado e-CNPJ')
            ->assertSee('1 vencimento(s) da empresa vencido(s)')
            ->assertSee('R$ 20,00'); // 240 por ano = 20 por mês

        $this->actingAs($director)->get(route('executive.index', ['mes' => now()->subMonth()->format('Y-m')]))->assertOk();
        $this->actingAs($director)->get(route('executive.index', ['mes' => 'lixo']))->assertOk();
    }
}
