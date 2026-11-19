<?php

return [
    /*
    | Permite que qualquer pessoa crie a própria conta (perfil "Usuário")
    | pela tela de cadastro. Em empresa, o normal é deixar false e o admin
    | criar as contas em Admin > Usuários.
    */
    'registration' => (bool) env('HELPDESK_REGISTRATION', false),

    /*
    | Respostas por e-mail
    | -------------------------------------------------------------------
    | Os e-mails do sistema saem com "Responder para" = esta caixa. Quando o
    | funcionário responde, o comando `php artisan chamados:ler-emails`
    | (agendado a cada minuto) lê a caixa via IMAP e registra a resposta
    | no chamado certo.
    */
    'inbound' => [
        'enabled' => (bool) env('HELPDESK_INBOUND_ENABLED', false),
        'address' => env('HELPDESK_INBOUND_ADDRESS'),   // ex.: chamados@empresa.com.br

        'imap' => [
            'host' => env('HELPDESK_IMAP_HOST'),            // ex.: outlook.office365.com / imap.gmail.com
            'port' => (int) env('HELPDESK_IMAP_PORT', 993),
            'encryption' => env('HELPDESK_IMAP_ENCRYPTION', 'ssl'),
            'validate_cert' => (bool) env('HELPDESK_IMAP_VALIDATE_CERT', true),
            'username' => env('HELPDESK_IMAP_USERNAME'),
            'password' => env('HELPDESK_IMAP_PASSWORD'),    // senha de app ou token OAuth
            'authentication' => env('HELPDESK_IMAP_AUTH'),  // null (senha) ou "oauth"
            'folder' => env('HELPDESK_IMAP_FOLDER', 'INBOX'),
            'processed_folder' => env('HELPDESK_IMAP_PROCESSED_FOLDER'), // opcional: move os lidos para cá
        ],
    ],

    /*
    | Link "Feito com ..." no rodapé e na tela de login, de volta para o site de vendas.
    | Por cliente, liga/desliga com: php artisan helpdesk:marca --credito=nao
    */
    'credit' => [
        'name' => env('HELPDESK_CREDIT_NAME', 'Fluxdesk'),
        'url' => env('HELPDESK_CREDIT_URL', 'https://fluxdesk.com.br'),
    ],
];
