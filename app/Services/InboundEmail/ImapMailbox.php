<?php

namespace App\Services\InboundEmail;

use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;

/**
 * Conexão com a caixa de respostas por e-mail (config helpdesk.inbound.imap).
 */
class ImapMailbox
{
    /**
     * @param  array{host: ?string, port: int, encryption: ?string, validate_cert?: bool, username: ?string, password: ?string, authentication?: ?string}  $config
     */
    public static function connect(array $config): Client
    {
        $client = app(ClientManager::class)->make([
            'host' => $config['host'],
            'port' => $config['port'],
            'encryption' => $config['encryption'] ?: false,
            'validate_cert' => $config['validate_cert'] ?? true,
            'username' => $config['username'],
            'password' => $config['password'],
            'protocol' => 'imap',
            'authentication' => ($config['authentication'] ?? null) ?: null,
        ]);
        // Quedas rápidas da conexão com o provedor acontecem: tenta mais uma vez antes de desistir.
        retry(2, fn () => $client->connect(), 5000);

        return $client;
    }
}
