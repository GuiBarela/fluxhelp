<?php

namespace Tests\Feature;

use App\Console\Commands\ReadTicketEmails;
use App\Models\User;
use App\Notifications\SystemHealthNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;
use Mockery;
use Tests\TestCase;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Exceptions\ConnectionFailedException;
use Webklex\PHPIMAP\Folder;
use Webklex\PHPIMAP\Query\WhereQuery;
use Webklex\PHPIMAP\Support\MessageCollection;

/**
 * Quedas passageiras da conexão IMAP não devem virar erro (nem alerta);
 * a caixa fora do ar por vários minutos, sim.
 */
class InboundConnectionTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        Log::spy();

        config([
            'helpdesk.inbound.enabled' => true,
            'helpdesk.inbound.imap' => [
                'host' => 'imap.exemplo.test', 'port' => 993, 'encryption' => 'ssl', 'validate_cert' => true,
                'username' => 'chamados@exemplo.test', 'password' => 'x', 'authentication' => null,
                'folder' => 'INBOX', 'processed_folder' => null,
            ],
        ]);

        $this->client = Mockery::mock(Client::class);
        $this->mock(ClientManager::class, fn ($m) => $m->shouldReceive('make')->andReturn($this->client));
    }

    private function failingConnection(): void
    {
        $this->client->shouldReceive('connect')->andThrow(new ConnectionFailedException('connection failed'));
    }

    public function test_a_single_drop_is_retried_and_only_logged_as_warning(): void
    {
        $this->failingConnection();

        $this->artisan('chamados:ler-emails')->assertSuccessful();

        $this->client->shouldHaveReceived('connect')->twice(); // tentou de novo
        Sleep::assertSleptTimes(1);
        $this->assertSame(1, Cache::get(ReadTicketEmails::FAILURES_KEY));
        Log::shouldHaveReceived('warning')->once();
        Log::shouldNotHaveReceived('error');
    }

    public function test_five_failures_in_a_row_become_an_error_and_a_health_alert(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $this->failingConnection();
        Cache::forever(ReadTicketEmails::FAILURES_KEY, ReadTicketEmails::ALERT_AFTER - 1);

        $this->artisan('chamados:ler-emails')->assertFailed();

        Log::shouldHaveReceived('error')->once()->withArgs(fn ($message) => str_contains($message, 'Caixa de chamados inacessível'));

        // O alerta de saúde também aponta a caixa
        $heartbeat = tempnam(sys_get_temp_dir(), 'agendador'); // agendador "vivo"
        config(['helpdesk.health.heartbeat_file' => $heartbeat]);
        $this->artisan('painel:saude');
        Notification::assertSentTo($admin, SystemHealthNotification::class,
            fn ($n) => collect($n->problems)->contains(fn ($p) => str_contains($p, 'caixa de chamados não responde')));
    }

    /** Caso real (23/11): o Zoho fecha a conexão antes do disconnect() — não pode virar erro. */
    public function test_connection_closed_by_provider_at_the_end_is_not_an_error(): void
    {
        $query = Mockery::mock(WhereQuery::class);
        $query->shouldReceive('leaveUnread', 'setFetchOrder', 'limit', 'whereUnseen')->andReturnSelf();
        $query->shouldReceive('get')->andReturn(new MessageCollection);
        $folder = Mockery::mock(Folder::class);
        $folder->shouldReceive('query')->andReturn($query);
        $this->client->shouldReceive('connect')->once();
        $this->client->shouldReceive('getFolderByPath')->with('INBOX')->andReturn($folder);
        $this->client->shouldReceive('disconnect')->andThrow(new \ErrorException('fread(): SSL: An existing connection was forcibly closed by the remote host'));

        $this->artisan('chamados:ler-emails')->assertSuccessful();
        Log::shouldNotHaveReceived('error');
    }

    public function test_success_resets_the_failure_counter(): void
    {
        Cache::forever(ReadTicketEmails::FAILURES_KEY, 7);
        $query = Mockery::mock(WhereQuery::class);
        $query->shouldReceive('leaveUnread', 'setFetchOrder', 'limit', 'whereUnseen')->andReturnSelf();
        $query->shouldReceive('get')->andReturn(new MessageCollection);
        $folder = Mockery::mock(Folder::class);
        $folder->shouldReceive('query')->andReturn($query);
        $this->client->shouldReceive('connect')->once();
        $this->client->shouldReceive('getFolderByPath')->with('INBOX')->andReturn($folder);
        $this->client->shouldReceive('disconnect')->once();

        $this->assertSame(0, Artisan::call('chamados:ler-emails'));
        $this->assertStringContainsString('Nenhum e-mail novo.', Artisan::output());

        $this->assertNull(Cache::get(ReadTicketEmails::FAILURES_KEY));
        Log::shouldHaveReceived('info')->withArgs(fn ($message) => str_contains($message, 'voltou a responder'));
    }
}
