<?php

namespace App\Services\InboundEmail;

/**
 * Um e-mail recebido, em formato neutro (não depende da biblioteca IMAP).
 * Isso permite testar o processamento sem servidor de e-mail.
 */
final class InboundMessage
{
    /**
     * @param  list<string>  $references  IDs dos cabeçalhos In-Reply-To e References
     * @param  list<array{name:string,content:string,mime:?string}>  $attachments
     */
    public function __construct(
        public readonly ?string $messageId,
        public readonly string $fromEmail,
        public readonly ?string $fromName,
        public readonly string $subject,
        public readonly ?string $text,
        public readonly ?string $html = null,
        public readonly array $references = [],
        public readonly array $attachments = [],
        public readonly bool $isAutoReply = false,
        public readonly bool $sentBySystem = false, // tem o cabeçalho X-Chamado que o próprio painel coloca
    ) {}
}
