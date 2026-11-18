<?php

namespace App\Services\InboundEmail;

use App\Notifications\TicketNotification;

/**
 * Extrai só o texto NOVO de uma resposta de e-mail, removendo a mensagem citada,
 * cabeçalhos "Em ... escreveu:" (Gmail), "De:/Enviado:" (Outlook) e assinaturas.
 */
class ReplyParser
{
    public function extract(?string $text, ?string $html = null): string
    {
        $body = filled($text) ? $text : $this->htmlToText((string) $html);
        $body = str_replace(["\r\n", "\r"], "\n", $body);

        $cut = [
            // Linha-guia que colocamos nos nossos e-mails
            '/^.*'.preg_quote(TicketNotification::REPLY_MARKER, '/').'.*$/mu',
            // Gmail / Apple Mail (pode quebrar em 2 linhas): "Em seg., 17 de nov. ... <x@y> escreveu:"
            '/^\s*(Em|On)\s[^\n]{0,300}(\n[^\n]{0,300})?\s(escreveu|wrote)\s*:\s*$/mu',
            // Outlook: bloco "De: ... / Enviado: ..." ou "From: ... / Sent: ..."
            '/^\s*\*?(De|From)\s*:\*?\s.*\n(.*\n){0,3}?\s*\*?(Enviado|Enviada|Sent|Data|Date)\s*:/miu',
            '/^\s*-{2,}\s*(Mensagem original|Original Message)\s*-{2,}\s*$/miu',
            '/^\s*_{10,}\s*$/mu',
            // Assinatura padrão "-- "
            '/^-- $/mu',
            // Rodapés de celular
            '/^\s*(Enviado do meu|Sent from my)\s.*$/miu',
        ];

        foreach ($cut as $pattern) {
            if (preg_match($pattern, $body, $m, PREG_OFFSET_CAPTURE)) {
                $body = substr($body, 0, $m[0][1]);
            }
        }

        // Remove linhas citadas com ">" que sobrarem
        $lines = array_filter(explode("\n", $body), fn ($l) => ! preg_match('/^\s*>/', $l));
        $body = implode("\n", $lines);

        // Normaliza espaços em branco
        $body = preg_replace("/[ \t]+\n/", "\n", $body);
        $body = preg_replace("/\n{3,}/", "\n\n", $body);

        return trim($body);
    }

    private function htmlToText(string $html): string
    {
        // Remove a parte citada típica do Gmail/Outlook antes de converter
        $html = preg_replace('/<(blockquote|div class="gmail_quote")[\s\S]*$/i', '', $html) ?? $html;
        $html = preg_replace('/<(style|script|head)[^>]*>[\s\S]*?<\/\1>/i', '', $html) ?? $html;
        $html = preg_replace('/<br\s*\/?>/i', "\n", $html);
        $html = preg_replace('/<\/(p|div|li|tr|h[1-6])>/i', "\n", $html);

        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
