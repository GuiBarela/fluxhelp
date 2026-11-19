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
        $client = (new ClientManager)->make([
            'host' => $config['host'],
            'port' => $config['port'],
            'encryption' => $config['encryption'] ?: false,
            'validate_cert' => $config['validate_cert'] ?? true,
            'username' => $config['username'],
            'password' => $config['password'],
            'protocol' => 'imap',
            'authentication' => ($config['authentication'] ?? null) ?: null,
        ]);
        $client->connect();

        return $client;
    }
}
