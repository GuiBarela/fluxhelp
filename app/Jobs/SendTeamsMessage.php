<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

/**
 * Envia um cartão (Adaptive Card) para o webhook do Teams.
 * Funciona com o fluxo "Postar em um canal quando uma solicitação de webhook for recebida"
 * (Workflows/Power Automate) e com os conectores "Incoming Webhook" antigos.
 */
class SendTeamsMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    /** @param  array<string, string>  $facts */
    public function __construct(
        public string $webhook,
        public string $title,
        public string $text,
        public array $facts = [],
        public ?string $url = null,
        public string $color = 'default',
    ) {}

    public function handle(): void
    {
        Http::timeout(15)->post($this->webhook, self::payload($this->title, $this->text, $this->facts, $this->url, $this->color))->throw();
    }

    /** @param  array<string, string>  $facts */
    public static function payload(string $title, string $text, array $facts = [], ?string $url = null, string $color = 'default'): array
    {
        $body = [
            ['type' => 'TextBlock', 'text' => $title, 'weight' => 'Bolder', 'size' => 'Medium', 'color' => $color, 'wrap' => true],
            ['type' => 'TextBlock', 'text' => $text, 'wrap' => true],
        ];

        if ($facts) {
            $body[] = ['type' => 'FactSet', 'facts' => collect($facts)->map(fn ($v, $k) => ['title' => $k, 'value' => (string) $v])->values()->all()];
        }

        return [
            'type' => 'message',
            'attachments' => [[
                'contentType' => 'application/vnd.microsoft.card.adaptive',
                'content' => array_filter([
                    '$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json',
                    'type' => 'AdaptiveCard',
                    'version' => '1.4',
                    'body' => $body,
                    'actions' => $url ? [['type' => 'Action.OpenUrl', 'title' => 'Abrir no painel', 'url' => $url]] : null,
                ]),
            ]],
        ];
    }
}
