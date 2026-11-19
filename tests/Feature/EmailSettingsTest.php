<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Notifications\TicketNotification;
use App\Support\MailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmailSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function smtpForm(array $overrides = []): array
    {
        return array_merge([
            'modo' => 'smtp',
            'smtp_host' => 'smtp.acme.test',
            'smtp_porta' => 465,
            'smtp_seguranca' => 'ssl',
            'smtp_usuario' => 'chamados@acme.test',
            'smtp_senha' => 'senha-de-app-123',
            'smtp_remetente' => 'Chamados@Acme.test',
            'respostas_ativo' => '0',
        ], $overrides);
    }

    public function test_only_admin_can_manage_email(): void
    {
        $tecnico = User::factory()->tecnico()->create();

        $this->actingAs($tecnico)->get('/admin/email')->assertForbidden();
        $this->actingAs($tecnico)->put('/admin/email', $this->smtpForm())->assertForbidden();
        $this->actingAs($tecnico)->post('/admin/email/teste')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())->get('/admin/email')
            ->assertOk()->assertSee('Envio padrão')->assertSee('Respostas por e-mail');
    }

    public function test_sender_name_follows_brand_and_default_mode_uses_server_mailer(): void
    {
        Setting::put('marca.produto', 'Central TI');
        MailSettings::apply();

        $this->assertSame('Central TI', config('mail.from.name'));
        $this->assertSame('array', config('mail.default'));
    }

    public function test_company_smtp_is_saved_encrypted_and_applied(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put('/admin/email', $this->smtpForm())->assertSessionHasNoErrors();

        $stored = DB::table('settings')->where('key', MailSettings::SMTP_KEY)->value('value');
        $this->assertStringNotContainsString('senha-de-app-123', $stored);

        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.acme.test', config('mail.mailers.smtp.host'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertSame('senha-de-app-123', config('mail.mailers.smtp.password'));
        $this->assertSame('chamados@acme.test', config('mail.from.address'));

        // Senha em branco mantém a salva
        $this->actingAs($admin)->put('/admin/email', $this->smtpForm(['smtp_senha' => '', 'smtp_seguranca' => 'tls', 'smtp_porta' => 587]));
        $this->assertSame('senha-de-app-123', config('mail.mailers.smtp.password'));
        $this->assertSame('smtp', config('mail.mailers.smtp.scheme'));

        // Voltar ao padrão usa o envio do servidor, mas guarda os dados do SMTP
        $this->actingAs($admin)->put('/admin/email', ['modo' => 'padrao', 'respostas_ativo' => '0']);
        $this->assertSame('array', config('mail.default'));
        $this->assertSame('smtp.acme.test', Setting::get(MailSettings::SMTP_KEY)['host']);
        $this->assertSame('senha-de-app-123', MailSettings::decrypt(Setting::get(MailSettings::SMTP_KEY)['password']));
    }

    public function test_required_fields_depend_on_what_is_turned_on(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put('/admin/email', ['modo' => 'smtp', 'respostas_ativo' => '1'])
            ->assertSessionHasErrors(['smtp_host', 'smtp_porta', 'smtp_remetente', 'respostas_endereco', 'imap_host', 'imap_usuario', 'imap_senha']);

        $this->actingAs($admin)->put('/admin/email', ['modo' => 'qualquer'])->assertSessionHasErrors('modo');
        $this->assertNull(Setting::get(MailSettings::MODE_KEY));
    }

    public function test_reply_mailbox_from_screen_turns_on_email_replies(): void
    {
        $this->actingAs(User::factory()->admin()->create())->put('/admin/email', [
            'modo' => 'padrao',
            'respostas_ativo' => '1',
            'respostas_endereco' => 'respostas@acme.test',
            'imap_host' => 'imap.acme.test',
            'imap_porta' => 993,
            'imap_seguranca' => 'ssl',
            'imap_usuario' => 'respostas@acme.test',
            'imap_senha' => 'outra-senha',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(TicketNotification::emailRepliesEnabled());
        $this->assertSame('respostas@acme.test', config('helpdesk.inbound.address'));
        $this->assertSame('imap.acme.test', config('helpdesk.inbound.imap.host'));
        $this->assertSame('outra-senha', config('helpdesk.inbound.imap.password'));
        $this->assertSame('INBOX', config('helpdesk.inbound.imap.folder'));
    }

    public function test_send_test_email(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@acme.test']);

        $this->actingAs($admin)->post('/admin/email/teste')->assertSessionHas('status');
        $sent = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        $this->assertSame('admin@acme.test', $sent->first()->getEnvelope()->getRecipients()[0]->getAddress());

        // SMTP que não responde: mostra o erro em vez de quebrar a tela
        $this->actingAs($admin)->put('/admin/email', $this->smtpForm(['smtp_host' => '127.0.0.1', 'smtp_porta' => 1, 'smtp_seguranca' => 'tls']));
        $this->actingAs($admin)->post('/admin/email/teste')->assertSessionHas('email_test_error');
    }

    public function test_test_email_explains_when_server_only_logs(): void
    {
        config(['mail.default' => 'log']);

        $this->actingAs(User::factory()->admin()->create())->post('/admin/email/teste')
            ->assertSessionHas('email_test_error', fn (string $message) => str_contains($message, 'ainda não foi ligado'));
    }
}
