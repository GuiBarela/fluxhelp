<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\SystemHealthNotification;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SystemHealthTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo('2026-11-19 08:00');

        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'saude_'.uniqid();
        File::ensureDirectoryExists("{$this->dir}/logs");
        File::ensureDirectoryExists("{$this->dir}/backup");

        config([
            'helpdesk.health.heartbeat_file' => "{$this->dir}/agendador-ativo",
            'helpdesk.health.log_path' => "{$this->dir}/logs",
            'helpdesk.health.backup_path' => null,
        ]);

        $this->touchAt("{$this->dir}/agendador-ativo", now()); // agendador vivo
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function touchAt(string $file, \DateTimeInterface $when): void
    {
        touch($file, $when->getTimestamp());
    }

    public function test_nothing_is_sent_when_everything_is_fine(): void
    {
        User::factory()->admin()->create();

        $this->artisan('painel:saude')->expectsOutput('Tudo certo.')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_admins_are_warned_when_the_scheduler_and_queue_stop(): void
    {
        $admin = User::factory()->admin()->create();
        $inactiveAdmin = User::factory()->admin()->create(['active' => false]);
        $user = User::factory()->create();

        $this->touchAt("{$this->dir}/agendador-ativo", now()->subMinutes(30));
        DB::table('jobs')->insert([
            'queue' => 'default', 'payload' => '{}', 'attempts' => 0,
            'available_at' => now()->subHour()->getTimestamp(), 'created_at' => now()->subHour()->getTimestamp(),
        ]);
        DB::table('failed_jobs')->insert([
            'uuid' => 'x', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}',
            'exception' => 'erro', 'failed_at' => now()->subHours(2),
        ]);

        $this->artisan('painel:saude')->assertSuccessful();

        Notification::assertSentTo($admin, SystemHealthNotification::class, function ($n) {
            $this->assertCount(3, $n->problems);
            $this->assertStringContainsString('agendador não roda desde 19/11/2026 07:30', $n->problems[0]);
            $this->assertStringContainsString('1 tarefa(s) parada(s) na fila', $n->problems[1]);
            $this->assertStringContainsString('1 tarefa(s) falharam', $n->problems[2]);

            return true;
        });
        Notification::assertNotSentTo([$inactiveAdmin, $user], SystemHealthNotification::class);
    }

    public function test_missing_scheduler_file_is_a_problem(): void
    {
        User::factory()->admin()->create();
        unlink("{$this->dir}/agendador-ativo");

        $this->artisan('painel:saude')->assertSuccessful();

        Notification::assertSentTimes(SystemHealthNotification::class, 1);
    }

    public function test_backup_must_be_recent_when_the_folder_is_configured(): void
    {
        $admin = User::factory()->admin()->create();
        config(['helpdesk.health.backup_path' => "{$this->dir}/backup"]);

        // Pasta vazia
        $this->artisan('painel:saude')->assertSuccessful();
        Notification::assertSentTo($admin, SystemHealthNotification::class, fn ($n) => str_contains($n->problems[0], 'Nenhum backup'));

        // Backup antigo (30 h)
        $old = "{$this->dir}/backup/painel_db_2026-11-18_0200.sql.zip";
        file_put_contents($old, 'x');
        $this->touchAt($old, now()->subHours(30));
        Notification::fake();
        $this->artisan('painel:saude')->assertSuccessful();
        Notification::assertSentTo($admin, SystemHealthNotification::class, fn ($n) => str_contains($n->problems[0], 'último backup do banco é de 18/11/2026 02:00'));

        // Backup de ontem à noite: ok
        $recent = "{$this->dir}/backup/painel_db_2026-11-18_2300.sql.zip";
        file_put_contents($recent, 'x');
        $this->touchAt($recent, now()->subHours(9));
        Notification::fake();
        $this->artisan('painel:saude')->assertSuccessful();
        Notification::assertNothingSent();
    }

    public function test_errors_from_the_last_24_hours_in_the_log_are_reported(): void
    {
        $admin = User::factory()->admin()->create();
        file_put_contents("{$this->dir}/logs/laravel-2026-11-18.log", implode("\n", [
            '[2026-11-17 09:00:00] production.ERROR: antigo, fora das 24h',
            '[2026-11-18 10:00:00] production.WARNING: aviso não conta',
            '[2026-11-18 15:00:00] production.ERROR: Falha ao ler a caixa de e-mail {"exception":"..."}',
            '#0 stack trace não conta',
        ]));

        $this->artisan('painel:saude')->assertSuccessful();

        Notification::assertSentTo($admin, SystemHealthNotification::class, function ($n) {
            $this->assertCount(1, $n->problems);
            $this->assertStringStartsWith('1 erro(s) registrado(s) no log', $n->problems[0]);
            $this->assertStringContainsString('Falha ao ler a caixa de e-mail', $n->problems[0]);

            return true;
        });
    }

    /** O "painel:saude failed" que versões antigas gravavam não pode manter o aviso vivo sozinho. */
    public function test_own_scheduler_failure_lines_are_not_counted(): void
    {
        User::factory()->admin()->create();
        file_put_contents("{$this->dir}/logs/laravel-2026-11-18.log",
            '[2026-11-18 08:00:14] production.ERROR: Scheduled command ["php.exe" "artisan" painel:saude] failed with exit code [1]. {"exception":"..."}');

        $this->artisan('painel:saude')->expectsOutput('Tudo certo.')->assertSuccessful();
        Notification::assertNothingSent();
    }

    public function test_test_option_sends_even_when_everything_is_fine(): void
    {
        $admin = User::factory()->admin()->create();

        $this->artisan('painel:saude --teste')->assertSuccessful();

        Notification::assertSentTo($admin, SystemHealthNotification::class, fn ($n) => $n->problems === []);
        $this->assertStringContainsString('teste', (new SystemHealthNotification([]))->toMail($admin)->subject);
    }

    public function test_problem_email_lists_each_problem(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Ana Souza']);
        $mail = (new SystemHealthNotification(['Fila parada', 'Backup velho']))->toMail($admin);

        $this->assertStringContainsString('2 problema(s)', $mail->subject);
        $this->assertSame('Olá, Ana!', $mail->greeting);
        $this->assertContains('- Fila parada', $mail->introLines);
        $this->assertContains('- Backup velho', $mail->introLines);
    }

    public function test_scheduler_touches_the_heartbeat_and_runs_the_check_daily(): void
    {
        $events = collect(app(Schedule::class)->events());

        $this->assertTrue($events->contains(fn ($e) => $e->description === 'agendador-ativo' && $e->expression === '* * * * *'));
        $this->assertTrue($events->contains(fn ($e) => str_contains((string) $e->command, 'painel:saude') && $e->expression === '0 8 * * *'));
    }
}
