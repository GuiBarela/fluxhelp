<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\Sector;
use App\Models\User;
use App\Notifications\WelcomeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class SpreadsheetImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function csv(string $content, string $name = 'planilha.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function xlsx(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return new UploadedFile($path, 'planilha.xlsx', null, null, true);
    }

    // ---- Leitura de planilhas (Excel, CSV, modelos) ----------------------

    public function test_user_import_from_excel_style_csv(): void
    {
        $financeiro = Sector::factory()->create(['name' => 'Financeiro']);

        // CSV como o Excel em português salva: separador ";", Windows-1252 e títulos com acento
        $content = mb_convert_encoding("Nome;E-mail;Setor;Observações\nJosé Antônio;jose@empresa.test;Financeiro;caixa principal\n", 'Windows-1252', 'UTF-8');

        $this->actingAs(User::factory()->admin()->create())->post('/admin/usuarios/importar', ['file' => $this->csv($content), 'boas_vindas' => '1'])
            ->assertRedirect()->assertSessionHas('import', fn ($r) => $r['created'] === 1 && $r['errors'] === []);

        $jose = User::where('email', 'jose@empresa.test')->firstOrFail();
        $this->assertSame('José Antônio', $jose->name);
        $this->assertSame($financeiro->id, $jose->sector_id);
    }

    public function test_user_import_from_xlsx(): void
    {
        $file = $this->xlsx([
            ['nome', 'email', 'senha'],
            ['Ana', 'ana@empresa.test', 'SenhaForte123'],
            ['', '', ''],                            // linha vazia é ignorada
            ['Bia', 'bia@empresa.test', 123456789],  // número no Excel vira texto
        ]);

        $this->actingAs(User::factory()->admin()->create())->post('/admin/usuarios/importar', ['file' => $file])
            ->assertSessionHas('import', fn ($r) => $r['created'] === 2);

        $this->assertTrue(Hash::check('123456789', User::where('email', 'bia@empresa.test')->firstOrFail()->password));
    }

    public function test_import_rejects_wrong_files(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/usuarios/importar', ['file' => $this->csv("produto;telefone\nX;1\n")])
            ->assertSessionHasErrors('file');
        $this->actingAs($admin)->post('/admin/usuarios/importar', ['file' => UploadedFile::fake()->create('virus.exe', 10)])
            ->assertSessionHasErrors('file');

        $this->assertSame(1, User::count());
    }

    public function test_templates_download(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/usuarios/importar/modelo/xlsx')->assertOk()->assertDownload('modelo-usuarios.xlsx');
        $csv = $this->actingAs($admin)->get('/admin/usuarios/importar/modelo/csv');
        $csv->assertOk()->assertDownload('modelo-usuarios.csv');
        $this->assertStringStartsWith("\xEF\xBB\xBFnome;email;setor;perfil;senha;ativo", $csv->streamedContent());
    }

    // ---- Usuários: importação ------------------------------------------

    public function test_user_import_creates_accounts_directory_and_sends_welcome(): void
    {
        $admin = User::factory()->admin()->create();
        $financeiro = Sector::factory()->create(['name' => 'Financeiro']);
        $ti = Sector::factory()->it()->create(['name' => 'TI']);
        $csv = "Nome;E-mail;Setor;Perfil;Senha;Ativo\n".
            "Maria Souza;Maria@Empresa.test;financeiro;Usuário;;sim\n".
            "João Lima;joao@empresa.test;TI;;SenhaForte123;\n".
            "Paula Reis;paula@empresa.test;;Administrador;;não\n";

        $this->actingAs($admin)->post('/admin/usuarios/importar', [
            'file' => $this->csv($csv), 'boas_vindas' => '1', 'diretorio' => '1',
        ])->assertSessionHas('import', fn ($r) => $r['created'] === 3 && $r['errors'] === []);

        $maria = User::where('email', 'maria@empresa.test')->firstOrFail();
        $joao = User::where('email', 'joao@empresa.test')->firstOrFail();
        $paula = User::where('email', 'paula@empresa.test')->firstOrFail();

        $this->assertSame(Role::Usuario, $maria->role);
        $this->assertSame($financeiro->id, $maria->sector_id); // nome do setor sem diferenciar maiúsculas
        $this->assertSame($ti->id, $joao->sector_id);
        $this->assertTrue($joao->isStaff());
        $this->assertSame(Role::Admin, $paula->role);
        $this->assertNull($paula->sector_id);
        $this->assertFalse($paula->active);
        $this->assertTrue(Hash::check('SenhaForte123', $joao->password));

        // Boas-vindas só para quem veio sem senha e está ativo
        Notification::assertSentTo($maria, WelcomeNotification::class);
        Notification::assertNotSentTo($joao, WelcomeNotification::class);
        Notification::assertNotSentTo($paula, WelcomeNotification::class);

        $this->assertSame($maria->id, Employee::where('email', 'maria@empresa.test')->value('user_id'));
        $this->assertSame(3, Employee::count());
    }

    public function test_welcome_email_has_password_link(): void
    {
        $user = User::factory()->create(['name' => 'Maria Souza']);
        $mail = (new WelcomeNotification('token123'))->toMail($user);

        $this->assertStringContainsString('/reset-password/token123', $mail->actionUrl);
        $this->assertSame('Olá, Maria!', $mail->greeting);
    }

    public function test_user_import_validates_everything_first(): void
    {
        $admin = User::factory()->admin()->create();
        $csv = "nome;email;perfil;ativo;senha\nOk;ok@empresa.test;;;\nX;x@empresa.test;chefe;;\nY;y@empresa.test;;talvez;\nZ;z@empresa.test;;;123\n";

        $this->actingAs($admin)->post('/admin/usuarios/importar', ['file' => $this->csv($csv)])
            ->assertSessionHas('import', fn ($r) => array_keys($r['errors']) === [3, 4, 5]);

        $this->assertSame(1, User::count()); // só o admin
    }

    public function test_user_import_never_changes_existing_password_and_protects_self(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@empresa.test']);
        $compras = Sector::factory()->create(['name' => 'Compras']);
        $old = User::factory()->create(['email' => 'velho@empresa.test', 'name' => 'Nome Antigo', 'sector_id' => $compras->id]);

        $this->actingAs($admin)->post('/admin/usuarios/importar', [
            'file' => $this->csv("nome;email;setor;senha\nNome Novo;velho@empresa.test;;OutraSenha123\n"), 'atualizar' => '1',
        ])->assertSessionHas('import', fn ($r) => $r['updated'] === 1);

        $old->refresh();
        $this->assertSame('Nome Novo', $old->name);
        $this->assertSame($compras->id, $old->sector_id);    // vazio na planilha = mantém
        $this->assertTrue(Hash::check('password', $old->password)); // senha não muda

        $this->actingAs($admin)->post('/admin/usuarios/importar', [
            'file' => $this->csv("nome;email;perfil\nEu;admin@empresa.test;Usuário\n"), 'atualizar' => '1',
        ])->assertSessionHas('import', fn ($r) => isset($r['errors'][2]));
        $this->assertSame(Role::Admin, $admin->fresh()->role);
    }

    public function test_only_admin_can_import_users(): void
    {
        $this->actingAs(User::factory()->tecnico()->create())->get('/admin/usuarios/importar')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get('/admin/usuarios/importar')->assertOk()->assertSee('Baixe o modelo');
    }
}
