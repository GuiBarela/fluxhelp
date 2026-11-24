<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Employee;
use App\Models\User;
use App\Services\Import\EmployeeImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Funcionários divididos por local: Contagem, Ribeirão das Neves e Campinas. */
class EmployeeLocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_tabs_filter_by_location_with_counts(): void
    {
        $viewer = User::factory()->create(); // uso geral consulta funcionários
        Employee::factory()->create(['name' => 'Ana Contagem', 'location' => 'Contagem', 'extension' => '2101']);
        Employee::factory()->create(['name' => 'Beto Neves', 'location' => 'Ribeirão das Neves', 'extension' => '3101']);
        Employee::factory()->create(['name' => 'Caio Campinas', 'location' => 'Campinas']);
        Employee::factory()->create(['name' => 'Dora Sem Local']);

        $this->actingAs($viewer)->get(route('employees.index'))->assertOk()
            ->assertSee('Ana Contagem')->assertSee('Caio Campinas')->assertSee('Sem local')->assertSeeInOrder(['Contagem', 'Ribeirão das Neves', 'Campinas']);

        $this->actingAs($viewer)->get(route('employees.index', ['local' => 'Ribeirão das Neves']))
            ->assertSee('Beto Neves')->assertDontSee('Ana Contagem')->assertDontSee('Caio Campinas');
        $this->actingAs($viewer)->get(route('employees.index', ['local' => 'sem']))
            ->assertSee('Dora Sem Local')->assertDontSee('Ana Contagem');

        // Lista de ramais também por local
        $this->actingAs($viewer)->get(route('employees.extensions', ['local' => 'Contagem']))
            ->assertSee('Ana Contagem')->assertDontSee('Beto Neves');

        $csv = $this->actingAs($viewer)->get(route('employees.export', ['format' => 'csv', 'local' => 'Campinas']))->streamedContent();
        $this->assertStringContainsString('Caio Campinas', $csv);
        $this->assertStringNotContainsString('Ana Contagem', $csv);
    }

    /** Caso real (24/11): "Ribeirão das Neves" digitado no Excel era recusado; copiado da mensagem, passava. */
    public function test_location_ignores_invisible_characters_from_excel(): void
    {
        foreach ([
            "Ribeirão das Neves\u{00A0}",      // espaço "inseparável" no fim (autocompletar do Excel)
            'Ribeirão  das Neves',             // dois espaços
            "Ribeirão das Neves\u{200B}",      // caractere de largura zero (copiado da web/WhatsApp)
            "Ribeira\u{0303}o das Neves",      // "ã" decomposto (a + ~)
            ' ribeirao das neves ',
        ] as $typed) {
            $this->assertSame('Ribeirão das Neves', Employee::matchLocation($typed), json_encode($typed));
        }
        $this->assertNull(Employee::matchLocation('Betim'));
        $this->assertNull(Employee::matchLocation('   '));
    }

    public function test_form_and_import_set_the_location(): void
    {
        $hr = User::factory()->withPermissions([...Permission::defaults(), Permission::EmployeesManage])->create();

        $this->actingAs($hr)->post(route('employees.store'), ['name' => 'Eva', 'location' => 'Campinas', 'active' => '1'])->assertRedirect();
        $this->assertSame('Campinas', Employee::where('name', 'Eva')->value('location'));
        $this->actingAs($hr)->post(route('employees.store'), ['name' => 'Fred', 'location' => 'Belo Horizonte', 'active' => '1'])->assertSessionHasErrors('location');

        $result = app(EmployeeImporter::class)->import([
            ['line' => 2, 'data' => ['nome' => 'Gil', 'local' => 'ribeirao das neves', 'ativo' => 'sim']],
        ], updateExisting: true, createSectors: false);
        $this->assertFalse($result->failed());
        $this->assertSame('Ribeirão das Neves', Employee::where('name', 'Gil')->value('location'));

        $bad = app(EmployeeImporter::class)->import([['line' => 2, 'data' => ['nome' => 'Hugo', 'local' => 'Betim', 'ativo' => 'sim']]], true, false);
        $this->assertTrue($bad->failed());
    }
}
