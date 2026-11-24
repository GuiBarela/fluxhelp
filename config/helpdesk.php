<?php

return [
    /*
    | Permite que qualquer pessoa crie a própria conta (perfil "Usuário")
    | pela tela de cadastro. Em empresa, o normal é deixar false e o admin
    | criar as contas em Admin > Usuários.
    */
    'registration' => (bool) env('HELPDESK_REGISTRATION', false),

    /*
    | Locais (unidades) da empresa: dividem a tela de funcionários e a lista de ramais.
    | Para incluir um local novo, acrescente aqui e rode "php artisan optimize".
    */
    'locations' => ['Contagem', 'Ribeirão das Neves', 'Campinas'],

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
        'name' => env('HELPDESK_CREDIT_NAME', 'Fluxhelp'),
        'url' => env('HELPDESK_CREDIT_URL', 'https://fluxhelp.com.br'),
    ],

    /*
    | Verificação de saúde (php artisan painel:saude)
    | -------------------------------------------------------------------
    | Roda todo dia às 8h e também logo após o backup noturno (tarefa do
    | Windows, independente do agendador). Se algo estiver errado, manda
    | e-mail na hora (sem fila) para os administradores.
    */
    'health' => [
        // Pasta dos backups (painel_db_*.sql.zip). Vazio = não confere backup.
        'backup_path' => env('HELPDESK_BACKUP_PATH'),
        'backup_max_hours' => (int) env('HELPDESK_BACKUP_MAX_HOURS', 26),
        // Arquivo que o agendador atualiza a cada minuto.
        'heartbeat_file' => storage_path('framework/agendador-ativo'),
        'heartbeat_max_minutes' => 10,
        'queue_max_minutes' => 15,
        'min_free_disk_percent' => 10,
        'log_path' => storage_path('logs'),
    ],
];
