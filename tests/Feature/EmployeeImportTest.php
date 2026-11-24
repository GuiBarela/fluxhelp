<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Employee;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Importação do diretório de funcionários por planilha (só administradores). */
class EmployeeImportTest extends TestCase
{
    use RefreshDatabase;

    private function csv(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('funcionarios.csv', $content);
    }

    public function test_only_admins_see_and_use_the_import(): void
    {
        $rh = User::factory()->withPermissions([Permission::EmployeesView, Permission::EmployeesManage])->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($rh)->get(route('employees.index'))->assertOk()->assertDontSee('Importar planilha');
        $this->actingAs($rh)->get(route('employees.import'))->assertForbidden();
        $this->actingAs($rh)->post(route('employees.import.store'), ['file' => $this->csv("nome\nX")])->assertForbidden();

        $this->actingAs($admin)->get(route('employees.index'))->assertSee('Importar planilha');
        $this->actingAs($admin)->get(route('employees.import'))->assertOk();
        $this->actingAs($admin)->get(route('employees.import.template', 'xlsx'))->assertOk();
    }

    public function test_imports_employees_links_accounts_and_can_create_sectors(): void
    {
        $admin = User::factory()->admin()->create();
        Sector::factory()->create(['name' => 'Financeiro']);
        $maria = User::factory()->create(['email' => 'maria@empresa.test']);

        $csv = "nome;email;setor;cargo;telefone;ramal;ativo\n"
            ."Maria Souza;Maria@empresa.test;financeiro;Analista;(11) 98888-7777;2101;sim\n"
            ."João Lima;joao@empresa.test;Logística;Motorista;;;\n";

        // Setor inexistente sem a opção: nada é gravado
        $this->actingAs($admin)->post(route('employees.import.store'), ['file' => $this->csv($csv)])->assertSessionHas('import');
        $this->assertSame(0, Employee::count());

        $this->actingAs($admin)->post(route('employees.import.store'), ['file' => $this->csv($csv), 'criar_setores' => '1'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, '2 novo(s)'));

        $ana = Employee::where('email', 'maria@empresa.test')->firstOrFail();
        $this->assertSame($maria->id, $ana->user_id);
        $this->assertSame('Financeiro', $ana->sector->name);
        $this->assertSame('2101', $ana->extension);

        $logistica = Sector::where('name', 'Logística')->firstOrFail();
        $this->assertEqualsCanonicalizing(Permission::defaults(), $logistica->permissionList());
        $this->assertSame($logistica->id, Employee::where('name', 'João Lima')->value('sector_id'));
    }

    public function test_existing_employees_are_skipped_or_updated_without_erasing_data(): void
    {
        $admin = User::factory()->admin()->create();
        Employee::factory()->create(['name' => 'Maria Souza', 'email' => 'maria@empresa.test', 'phone' => '1133334444', 'job_title' => 'Analista']);
        $csv = "nome,email,cargo,telefone\nMaria S. Souza,maria@empresa.test,Coordenadora,\n";

        $this->actingAs($admin)->post(route('employees.import.store'), ['file' => $this->csv($csv)]);
        $this->assertSame('Analista', Employee::first()->job_title); // ignorada

        $this->actingAs($admin)->post(route('employees.import.store'), ['file' => $this->csv($csv), 'atualizar' => '1']);
        $employee = Employee::first();
        $this->assertSame('Coordenadora', $employee->job_title);
        $this->assertSame('Maria S. Souza', $employee->name);
        $this->assertSame('1133334444', $employee->phone); // telefone vazio na planilha não apaga
        $this->assertSame(1, Employee::count());
    }

    public function test_invalid_rows_are_reported_and_nothing_is_saved(): void
    {
        $admin = User::factory()->admin()->create();
        $csv = "nome,email,ramal,ativo\n,sem-nome@empresa.test,12,\nAna,email-invalido,abc,talvez\nBia,bia@empresa.test,,\nBia 2,bia@empresa.test,,\n";

        $this->actingAs($admin)->post(route('employees.import.store'), ['file' => $this->csv($csv)])
            ->assertSessionHas('import', fn ($r) => count($r['errors']) === 3);

        $this->assertSame(0, Employee::count());
    }
}
