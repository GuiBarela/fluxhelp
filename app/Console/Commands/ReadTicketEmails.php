<?php

namespace App\Console\Commands;

use App\Services\InboundEmail\InboundEmailProcessor;
use App\Services\InboundEmail\InboundMessage;
use Illuminate\Console\Command;
use Throwable;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Message;

/**
 * Lê a caixa de chamados (IMAP) e registra as respostas nos chamados.
 * Roda sozinho a cada minuto pelo agendador (routes/console.php).
 */
class ReadTicketEmails extends Command
{
    protected $signature = 'chamados:ler-emails {--limit=50 : Máximo de e-mails por execução}';

    protected $description = 'Lê a caixa de e-mail de chamados e registra as respostas';

    public function handle(InboundEmailProcessor $processor): int
    {
        if (! config('helpdesk.inbound.enabled')) {
            $this->warn('Respostas por e-mail desligadas (HELPDESK_INBOUND_ENABLED=false).');

            return self::SUCCESS;
        }

        $cfg = config('helpdesk.inbound.imap');

        try {
            $client = (new ClientManager)->make([
                'host' => $cfg['host'],
                'port' => $cfg['port'],
                'encryption' => $cfg['encryption'] ?: false,
                'validate_cert' => $cfg['validate_cert'],
                'username' => $cfg['username'],
                'password' => $cfg['password'],
                'protocol' => 'imap',
                'authentication' => $cfg['authentication'] ?: null,
            ]);
            $client->connect();

            $folder = $client->getFolderByPath($cfg['folder']);

            // Cria a pasta de processados na primeira execução, se ainda não existir.
            if ($cfg['processed_folder'] && ! $client->getFolderByPath($cfg['processed_folder'], soft_fail: true)) {
                rescue(fn () => $client->createFolder($cfg['processed_folder'], false), report: true);
            }
            // Com pasta de processados: lê TUDO da caixa de entrada (mesmo o que alguém já abriu no
            // webmail) e move depois de tratar. Sem ela: lê só os não lidos e marca como lido.
            $query = $folder->query()->leaveUnread()->setFetchOrder('asc')->limit((int) $this->option('limit'));
            $messages = ($cfg['processed_folder'] ? $query->all() : $query->whereUnseen())->get();
        } catch (Throwable $e) {
            report($e);
            $this->error('Não foi possível ler a caixa de e-mail: '.$e->getMessage());

            return self::FAILURE;
        }

        $rows = [];
        foreach ($messages as $message) {
            try {
                $result = $processor->process($this->toInbound($message));
            } catch (Throwable $e) {
                report($e);
                $result = ['status' => 'erro', 'motivo' => $e->getMessage()];
            }

            $rows[] = [(string) $message->getSubject(), $result['status'], $result['motivo']];

            // Marca como lido para não processar de novo (inclusive os ignorados).
            if ($result['status'] !== 'erro') {
                $message->setFlag('Seen');
                if ($cfg['processed_folder']) {
                    rescue(fn () => $message->move($cfg['processed_folder']), report: true);
                }
            }
        }

        $client->disconnect();

        if ($rows) {
            $this->table(['Assunto', 'Resultado', 'Detalhe'], $rows);
        } else {
            $this->info('Nenhum e-mail novo.');
        }

        return self::SUCCESS;
    }

    private function toInbound(Message $message): InboundMessage
    {
        $from = $message->getFrom()->first();
        $header = $message->getHeader();

        $refs = array_merge(
            $this->ids((string) $message->get('in_reply_to')),
            $this->ids((string) $message->get('references')),
        );

        // Respostas automáticas: "Auto-Submitted: auto-replied", "X-Autoreply", assuntos típicos
        $auto = strtolower((string) $header?->get('auto_submitted'));
        $isAuto = ($auto !== '' && $auto !== 'no')
            || filled((string) $header?->get('x_autoreply'))
            || filled((string) $header?->get('x_autorespond'))
            || preg_match('/^(resposta autom[aá]tica|automatic reply|auto(matic)?[- ]?reply|out of office|ausente)/i', (string) $message->getSubject());

        $attachments = [];
        foreach ($message->getAttachments() as $att) {
            if (($att->disposition ?? 'attachment') === 'inline' && str_starts_with((string) $att->content_type, 'image/') && ! $att->name) {
                continue; // imagens de assinatura sem nome
            }
            $attachments[] = ['name' => (string) ($att->name ?: $att->filename ?: 'anexo'), 'content' => (string) $att->content, 'mime' => $att->getMimeType()];
        }

        return new InboundMessage(
            messageId: trim((string) $message->get('message_id'), '<> ') ?: null,
            fromEmail: (string) ($from->mail ?? ''),
            fromName: $from->personal ?? null,
            subject: (string) $message->getSubject(),
            text: $message->hasTextBody() ? $message->getTextBody() : null,
            html: $message->hasHTMLBody() ? $message->getHTMLBody() : null,
            references: $refs,
            attachments: $attachments,
            isAutoReply: (bool) $isAuto,
            sentBySystem: filled((string) $header?->get('x_chamado')),
        );
    }

    /** @return list<string> */
    private function ids(string $raw): array
    {
        preg_match_all('/<?([^<>\s]+@[^<>\s]+)>?/', $raw, $m);

        return $m[1];
    }
}
