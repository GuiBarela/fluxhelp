<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * E-mail configurado pelo administrador do cliente (Gestão → E-mail).
 *
 * - Envio "padrão": usa o MAIL_* do .env (o serviço de envio do servidor), só com o nome da marca.
 * - Envio "smtp": usa o servidor SMTP do próprio cliente, salvo na tela.
 * - Respostas por e-mail: a caixa IMAP salva na tela substitui a do .env.
 *
 * As senhas ficam criptografadas com a APP_KEY. Aplicado a cada requisição/comando pelo AppServiceProvider.
 */
class MailSettings
{
    public const MODE_KEY = 'email.modo';

    public const SMTP_KEY = 'email.smtp';

    public const INBOUND_KEY = 'email.respostas';

    public const MODE_DEFAULT = 'padrao';

    public const MODE_SMTP = 'smtp';

    private const SERVER_DEFAULTS = 'mail-settings.server-defaults';

    /**
     * Envio padrão do servidor (.env), lembrado antes de qualquer troca.
     *
     * @return array{mailer: string, from: ?string}
     */
    public static function serverDefaults(): array
    {
        if (! app()->bound(self::SERVER_DEFAULTS)) {
            app()->instance(self::SERVER_DEFAULTS, [
                'mailer' => (string) config('mail.default'),
                'from' => config('mail.from.address'),
            ]);
        }

        return app(self::SERVER_DEFAULTS);
    }

    public static function apply(): void
    {
        $server = self::serverDefaults();

        try {
            $mode = Setting::get(self::MODE_KEY, self::MODE_DEFAULT);
            $smtp = Setting::get(self::SMTP_KEY);
            $inbound = Setting::get(self::INBOUND_KEY);
        } catch (Throwable) {
            return; // banco ainda sem tabelas (antes do primeiro migrate)
        }

        config(['mail.from.name' => Brand::name()]);

        if ($mode === self::MODE_SMTP && is_array($smtp) && filled($smtp['host'] ?? null)) {
            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp' => array_merge(config('mail.mailers.smtp', []), [
                    'transport' => 'smtp',
                    'url' => null,
                    'scheme' => ($smtp['encryption'] ?? 'ssl') === 'ssl' ? 'smtps' : 'smtp',
                    'host' => $smtp['host'],
                    'port' => (int) ($smtp['port'] ?? 465),
                    'username' => $smtp['username'] ?? null,
                    'password' => self::decrypt($smtp['password'] ?? null),
                    'timeout' => 20,
                ]),
                'mail.from.address' => $smtp['from_address'] ?? $server['from'],
            ]);
        } else {
            config(['mail.default' => $server['mailer'], 'mail.from.address' => $server['from']]);
        }

        if (is_array($inbound)) {
            config([
                'helpdesk.inbound.enabled' => (bool) ($inbound['enabled'] ?? false),
                'helpdesk.inbound.address' => $inbound['address'] ?? null,
                'helpdesk.inbound.imap' => array_merge(config('helpdesk.inbound.imap', []), [
                    'host' => $inbound['host'] ?? null,
                    'port' => (int) ($inbound['port'] ?? 993),
                    'encryption' => $inbound['encryption'] ?? 'ssl',
                    'username' => $inbound['username'] ?? null,
                    'password' => self::decrypt($inbound['password'] ?? null),
                    'folder' => ($inbound['folder'] ?? null) ?: 'INBOX',
                ]),
            ]);
        }

        // O mailer já criado guardaria a configuração antiga
        if (app()->resolved('mail.manager')) {
            Mail::purge('smtp');
            Mail::purge($server['mailer']);
        }
    }

    public static function encrypt(string $secret): string
    {
        return Crypt::encryptString($secret);
    }

    public static function decrypt(?string $encrypted): ?string
    {
        if (blank($encrypted)) {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            return null; // APP_KEY trocada: a senha precisa ser digitada de novo
        }
    }
}
