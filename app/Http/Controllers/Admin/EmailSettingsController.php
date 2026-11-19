<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\InboundEmail\ImapMailbox;
use App\Support\Brand;
use App\Support\MailSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * E-mail da instalação (Gestão → E-mail): por onde os e-mails saem e a caixa das respostas por e-mail.
 */
class EmailSettingsController extends Controller
{
    public function index(): View
    {
        $smtp = Setting::get(MailSettings::SMTP_KEY) ?? [];
        $inbound = Setting::get(MailSettings::INBOUND_KEY);

        if (! is_array($inbound)) {
            // Ainda não salvo na tela: mostra o que estiver no .env
            $env = config('helpdesk.inbound');
            $inbound = [
                'enabled' => (bool) $env['enabled'],
                'address' => $env['address'],
                'host' => $env['imap']['host'],
                'port' => $env['imap']['port'],
                'encryption' => $env['imap']['encryption'],
                'username' => $env['imap']['username'],
                'password' => filled($env['imap']['password']) ? 'env' : null,
                'folder' => $env['imap']['folder'],
            ];
        }

        $server = MailSettings::serverDefaults();

        return view('admin.email-settings.index', [
            'mode' => Setting::get(MailSettings::MODE_KEY, MailSettings::MODE_DEFAULT),
            'smtp' => $smtp,
            'inbound' => $inbound,
            'serverFrom' => $server['from'],
            'serverSends' => $server['mailer'] !== 'log',
            'senderName' => Brand::name(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $smtp = Setting::get(MailSettings::SMTP_KEY) ?? [];
        $inbound = Setting::get(MailSettings::INBOUND_KEY) ?? [];
        $usesSmtp = $request->input('modo') === MailSettings::MODE_SMTP;
        $repliesOn = $request->boolean('respostas_ativo');

        $data = $request->validate([
            'modo' => ['required', Rule::in([MailSettings::MODE_DEFAULT, MailSettings::MODE_SMTP])],
            'smtp_host' => [Rule::requiredIf($usesSmtp), 'nullable', 'string', 'max:255'],
            'smtp_porta' => [Rule::requiredIf($usesSmtp), 'nullable', 'integer', 'between:1,65535'],
            'smtp_seguranca' => ['nullable', Rule::in(['ssl', 'tls'])],
            'smtp_usuario' => ['nullable', 'string', 'max:255'],
            'smtp_senha' => [Rule::requiredIf($usesSmtp && blank($smtp['password'] ?? null) && $request->filled('smtp_usuario')), 'nullable', 'string', 'max:255'],
            'smtp_remetente' => [Rule::requiredIf($usesSmtp), 'nullable', 'email', 'max:255'],
            'respostas_endereco' => [Rule::requiredIf($repliesOn), 'nullable', 'email', 'max:255'],
            'imap_host' => [Rule::requiredIf($repliesOn), 'nullable', 'string', 'max:255'],
            'imap_porta' => [Rule::requiredIf($repliesOn), 'nullable', 'integer', 'between:1,65535'],
            'imap_seguranca' => ['nullable', Rule::in(['ssl', 'tls'])],
            'imap_usuario' => [Rule::requiredIf($repliesOn), 'nullable', 'string', 'max:255'],
            'imap_senha' => [Rule::requiredIf($repliesOn && blank($inbound['password'] ?? null)), 'nullable', 'string', 'max:255'],
            'imap_pasta' => ['nullable', 'string', 'max:100'],
        ], [], [
            'smtp_host' => 'servidor SMTP', 'smtp_porta' => 'porta', 'smtp_usuario' => 'usuário', 'smtp_senha' => 'senha',
            'smtp_remetente' => 'endereço do remetente', 'respostas_endereco' => 'endereço que recebe as respostas',
            'imap_host' => 'servidor IMAP', 'imap_porta' => 'porta', 'imap_usuario' => 'usuário', 'imap_senha' => 'senha',
            'imap_pasta' => 'pasta',
        ]);

        Setting::putMany([
            MailSettings::MODE_KEY => $data['modo'],
            // Os dados do SMTP ficam guardados mesmo voltando para o envio padrão
            MailSettings::SMTP_KEY => [
                'host' => trim((string) ($data['smtp_host'] ?? $smtp['host'] ?? '')) ?: null,
                'port' => (int) ($data['smtp_porta'] ?? $smtp['port'] ?? 465),
                'encryption' => $data['smtp_seguranca'] ?? 'ssl',
                'username' => trim((string) ($data['smtp_usuario'] ?? '')) ?: null,
                'password' => filled($data['smtp_senha'] ?? null) ? MailSettings::encrypt($data['smtp_senha']) : ($smtp['password'] ?? null),
                'from_address' => isset($data['smtp_remetente']) ? strtolower(trim($data['smtp_remetente'])) : ($smtp['from_address'] ?? null),
            ],
            MailSettings::INBOUND_KEY => [
                'enabled' => $repliesOn,
                'address' => isset($data['respostas_endereco']) ? strtolower(trim($data['respostas_endereco'])) : ($inbound['address'] ?? null),
                'host' => trim((string) ($data['imap_host'] ?? $inbound['host'] ?? '')) ?: null,
                'port' => (int) ($data['imap_porta'] ?? $inbound['port'] ?? 993),
                'encryption' => $data['imap_seguranca'] ?? 'ssl',
                'username' => trim((string) ($data['imap_usuario'] ?? $inbound['username'] ?? '')) ?: null,
                'password' => filled($data['imap_senha'] ?? null) ? MailSettings::encrypt($data['imap_senha']) : ($inbound['password'] ?? null),
                'folder' => trim((string) ($data['imap_pasta'] ?? '')) ?: 'INBOX',
            ],
        ]);

        MailSettings::apply();

        return back()->with('status', 'Configurações de e-mail salvas.');
    }

    public function sendTest(Request $request): RedirectResponse
    {
        $email = $request->user()->email;

        if (config('mail.default') === 'log') {
            return back()->with('email_test_error', 'O envio padrão ainda não foi ligado no servidor: os e-mails estão indo só para o log. Use o SMTP da empresa ou peça ao suporte para ligar o envio padrão.');
        }

        try {
            Mail::raw(
                "Este é um e-mail de teste do {$this->systemName()}. Se ele chegou, o envio está funcionando.",
                fn (Message $message) => $message->to($email)->subject('Teste de e-mail — '.$this->systemName()),
            );
        } catch (Throwable $e) {
            return back()->with('email_test_error', 'O e-mail não foi enviado. O servidor respondeu: '.$e->getMessage());
        }

        return back()->with('status', "E-mail de teste enviado para {$email}. Confira a caixa de entrada (e o spam).");
    }

    public function testMailbox(): RedirectResponse
    {
        $config = config('helpdesk.inbound.imap');

        if (blank($config['host']) || blank($config['username'])) {
            return back()->with('imap_test_error', 'Preencha e salve os dados da caixa antes de testar.');
        }

        try {
            ImapMailbox::connect($config)->getFolderByPath($config['folder'] ?: 'INBOX')
                ?? throw new \RuntimeException("a pasta \"{$config['folder']}\" não existe.");
        } catch (Throwable $e) {
            return back()->with('imap_test_error', 'Não foi possível abrir a caixa: '.$e->getMessage());
        }

        return back()->with('status', 'A caixa de respostas abriu normalmente.');
    }

    private function systemName(): string
    {
        return Brand::name();
    }
}
