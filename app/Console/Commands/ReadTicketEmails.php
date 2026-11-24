<?php

namespace App\Console\Commands;

use App\Services\InboundEmail\ImapMailbox;
use App\Services\InboundEmail\InboundEmailProcessor;
use App\Services\InboundEmail\InboundMessage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;
use Webklex\PHPIMAP\Message;

/**
 * Lê a caixa de chamados (IMAP) e registra as respostas nos chamados.
 * Roda sozinho a cada minuto pelo agendador (routes/console.php).
 */
class ReadTicketEmails extends Command
{
    protected $signature = 'chamados:ler-emails {--limit=50 : Máximo de e-mails por execução}';

    protected $description = 'Lê a caixa de e-mail de chamados e registra as respostas';

    /** Falhas seguidas de conexão até virar erro (o comando roda a cada minuto). */
    public const ALERT_AFTER = 5;

    public const FAILURES_KEY = 'chamados:ler-emails:falhas-seguidas';

    public function handle(InboundEmailProcessor $processor): int
    {
        if (! config('helpdesk.inbound.enabled')) {
            $this->warn('Respostas por e-mail desligadas (Gestão → E-mail).');

            return self::SUCCESS;
        }

        $cfg = config('helpdesk.inbound.imap');

        try {
            $client = ImapMailbox::connect($cfg);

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
            return $this->connectionFailed($e);
        }

        $this->connectionRecovered();

        $rows = [];
        foreach ($messages as $message) {
            try {
                $result = $processor->process($this->toInbound($message));
            } catch (Throwable $e) {
                report($e);
                $result = ['status' => 'erro', 'motivo' => $e->getMessage()];
            }

            $rows[] = [(string) $message->getSubject(), $result['status'], $result['motivo']];

            // Marca como lido para não processar de novo (inclusive os ignorados). Se a conexão cair aqui,
            // o e-mail é lido de novo no próximo minuto e descartado pelo Message-ID (não duplica).
            if ($result['status'] !== 'erro') {
                rescue(fn () => $message->setFlag('Seen'), report: false);
                if ($cfg['processed_folder']) {
                    rescue(fn () => $message->move($cfg['processed_folder']), report: true);
                }
            }
        }

        // O provedor (Zoho) às vezes já fechou a conexão quando vamos encerrar: os e-mails já foram
        // tratados, então isso não é erro (antes virava "Scheduled command failed" no log).
        rescue(fn () => $client->disconnect(), report: false);

        if ($rows) {
            $this->table(['Assunto', 'Resultado', 'Detalhe'], $rows);
        } else {
            $this->info('Nenhum e-mail novo.');
        }

        return self::SUCCESS;
    }

    /**
     * Falha passageira (o provedor não respondeu num minuto) vira só aviso: os e-mails continuam na
     * caixa e são lidos na próxima execução. Depois de ALERT_AFTER falhas seguidas (≈ minutos), vira
     * ERRO no log — o painel:saude avisa os administradores — e se repete a cada hora enquanto durar.
     */
    private function connectionFailed(Throwable $e): int
    {
        $failures = (int) Cache::get(self::FAILURES_KEY, 0) + 1;
        Cache::forever(self::FAILURES_KEY, $failures);

        $reason = $e->getPrevious()?->getMessage() ?: $e->getMessage();
        $this->error("Não foi possível ler a caixa de e-mail ({$failures}ª falha seguida): {$e->getMessage()}");

        if ($failures >= self::ALERT_AFTER && ($failures - self::ALERT_AFTER) % 60 === 0) {
            Log::error("Caixa de chamados inacessível: {$failures} tentativas seguidas falharam (cerca de {$failures} minutos). As respostas por e-mail não estão entrando nos chamados.", ['motivo' => Str::limit($reason, 300)]);

            return self::FAILURE;
        }

        Log::warning("Leitura da caixa de chamados falhou ({$failures}ª seguida); tenta de novo no próximo minuto.", ['motivo' => Str::limit($reason, 300)]);

        return self::SUCCESS; // o agendador não registra como erro uma queda passageira
    }

    private function connectionRecovered(): void
    {
        $failures = (int) Cache::pull(self::FAILURES_KEY, 0);

        if ($failures >= self::ALERT_AFTER) {
            Log::info("Caixa de chamados voltou a responder depois de {$failures} tentativas com falha.");
        }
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
