<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Http\Middleware\RequireVaultTwoFactor;
use App\Models\EmailAccount;
use App\Models\Employee;
use App\Models\Sector;
use App\Models\User;
use App\Models\VaultLog;
use App\Notifications\WelcomeNotification;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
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

    private function tech(): User
    {
        return User::factory()->tecnico()->create();
    }

    /** Usuário com o código do autenticador do cofre já confirmado. */
    private function asVault(User $user): static
    {
        $user->forceFill(['two_factor_secret' => Totp::generateSecret(), 'two_factor_confirmed_at' => now()])->save();

        return $this->actingAs($user)->withSession([RequireVaultTwoFactor::SESSION_KEY => time()]);
    }

    // ---- Cofre: filtro por provedor --------------------------------------

    public function test_vault_can_be_filtered_by_provider(): void
    {
        EmailAccount::factory()->create(['email' => 'a@google.test', 'provider' => 'Google Workspace']);
        EmailAccount::factory()->create(['email' => 'b@m365.test', 'provider' => 'Microsoft 365']);
        EmailAccount::factory()->create(['email' => 'c@sem.test', 'provider' => null]);

        $this->asVault($this->tech())->get('/cofre?provedor=Google+Workspace')->assertOk()
            ->assertSee('a@google.test')->assertDontSee('b@m365.test')->assertDontSee('c@sem.test')
            ->assertSee('Microsoft 365 (1)');

        $this->asVault($this->tech())->get('/cofre?provedor=(sem)')->assertOk()
            ->assertSee('c@sem.test')->assertDontSee('a@google.test');
    }

    // ---- Cofre: importação ---------------------------------------------

    public function test_vault_import_from_excel_style_csv(): void
    {
        $tech = $this->tech();
        Employee::factory()->create(['name' => 'José Antônio', 'email' => 'jose@empresa.test']);

        // CSV como o Excel em português salva: separador ";", Windows-1252 e títulos com acento
        $content = mb_convert_encoding("E-mail;Senha;Funcionário;Provedor;Observações\njose@empresa.test;S3nha!1;Jose Antonio;Google Workspace;caixa principal\nvendas@empresa.test;S3nha!2;;Google Workspace;\n", 'Windows-1252', 'UTF-8');

        $this->asVault($tech)->post('/cofre/importar', ['file' => $this->csv($content)])
            ->assertRedirect()->assertSessionHas('import', fn ($r) => $r['created'] === 2 && $r['errors'] === []);

        $jose = EmailAccount::where('email', 'jose@empresa.test')->firstOrFail();
        $this->assertSame('S3nha!1', $jose->password);
        $this->assertSame('José Antônio', $jose->employee->name);
        $this->assertSame('caixa principal', $jose->notes);
        $this->assertStringNotContainsString('S3nha', DB::table('email_accounts')->where('id', $jose->id)->value('password'));
        $this->assertSame(2, VaultLog::where('action', 'importou')->count());
    }

    public function test_vault_import_from_xlsx(): void
    {
        $file = $this->xlsx([
            ['email', 'senha', 'provedor'],
            ['a@empresa.test', 'Senha123', 'Google Workspace'],
            ['', '', ''],                // linha vazia é ignorada
            ['b@empresa.test', 1234567, 'Google Workspace'], // número no Excel vira texto
        ]);

        $this->asVault($this->tech())->post('/cofre/importar', ['file' => $file])
            ->assertSessionHas('import', fn ($r) => $r['created'] === 2);

        $this->assertSame('1234567', EmailAccount::where('email', 'b@empresa.test')->firstOrFail()->password);
    }

    public function test_vault_import_with_any_error_imports_nothing(): void
    {
        $csv = "email;senha\nok@empresa.test;Senha1\nnao-e-email;Senha2\nsem-senha@empresa.test;\nok@empresa.test;Senha3\n";

        $this->asVault($this->tech())->post('/cofre/importar', ['file' => $this->csv($csv)])
            ->assertSessionHas('import', function ($r) {
                return array_keys($r['errors']) === [3, 4, 5] && $r['created'] === 0;
            });

        $this->assertSame(0, EmailAccount::count());
    }

    public function test_vault_import_skips_or_updates_existing_accounts(): void
    {
        $tech = $this->tech();
        EmailAccount::factory()->create(['email' => 'velha@empresa.test', 'password' => 'Antiga1', 'provider' => 'Google Workspace']);
        $csv = "email;senha\nvelha@empresa.test;Nova123\n";

        $this->asVault($tech)->post('/cofre/importar', ['file' => $this->csv($csv)])
            ->assertSessionHas('import', fn ($r) => $r['skipped'] === 1 && $r['updated'] === 0);
        $this->assertSame('Antiga1', EmailAccount::first()->password);

        $this->asVault($tech)->post('/cofre/importar', ['file' => $this->csv($csv), 'atualizar' => '1'])
            ->assertSessionHas('import', fn ($r) => $r['updated'] === 1);
        $this->assertSame('Nova123', EmailAccount::first()->password);
        $this->assertSame('Google Workspace', EmailAccount::first()->provider); // coluna ausente não apaga o valor
    }

    public function test_vault_import_rejects_wrong_files_and_is_protected(): void
    {
        $tech = $this->tech();

        $this->asVault($tech)->post('/cofre/importar', ['file' => $this->csv("nome;telefone\nX;1\n")])
            ->assertSessionHasErrors('file');
        $this->asVault($tech)->post('/cofre/importar', ['file' => UploadedFile::fake()->create('virus.exe', 10)])
            ->assertSessionHasErrors('file');

        $this->asVault(User::factory()->create())->get('/cofre/importar')->assertForbidden();

        $this->flushSession(); // sem o código do autenticador recente
        $this->actingAs($tech)->get('/cofre/importar')->assertRedirect(route('vault.two-factor'));
    }

    public function test_templates_download(): void
    {
        $this->asVault($this->tech())->get('/cofre/importar/modelo/xlsx')->assertOk()->assertDownload('modelo-cofre-emails.xlsx');
        $csv = $this->asVault($this->tech())->get('/cofre/importar/modelo/csv');
        $csv->assertOk()->assertDownload('modelo-cofre-emails.csv');
        $this->assertStringStartsWith("\xEF\xBB\xBFemail;senha;funcionario;provedor;observacoes", $csv->streamedContent());

        $this->actingAs(User::factory()->admin()->create())->get('/admin/usuarios/importar/modelo/xlsx')->assertOk()->assertDownload('modelo-usuarios.xlsx');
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
