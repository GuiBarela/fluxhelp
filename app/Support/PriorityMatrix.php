<?php

namespace App\Support;

use App\Enums\TicketPriority;

/**
 * Matriz impacto × urgência (ITIL): quem abre o chamado responde duas perguntas simples
 * e a prioridade sai daí, em vez de cada um escolher "urgente" para tudo.
 */
class PriorityMatrix
{
    public const IMPACTS = [
        'individual' => 'Só eu',
        'setor' => 'Meu setor / várias pessoas',
        'empresa' => 'A empresa toda (ou clientes)',
    ];

    public const URGENCIES = [
        'baixa' => 'Posso esperar',
        'media' => 'Atrapalha meu trabalho',
        'alta' => 'Parou meu trabalho',
    ];

    /** [impacto][urgência] => prioridade */
    private const MATRIX = [
        'individual' => ['baixa' => 'baixa', 'media' => 'media', 'alta' => 'media'],
        'setor' => ['baixa' => 'media', 'media' => 'media', 'alta' => 'alta'],
        'empresa' => ['baixa' => 'media', 'media' => 'alta', 'alta' => 'urgente'],
    ];

    public static function priority(string $impact, string $urgency): TicketPriority
    {
        return TicketPriority::from(self::MATRIX[$impact][$urgency] ?? 'media');
    }

    /** A matriz inteira, para a tela calcular na hora. @return array<string, array<string, string>> */
    public static function table(): array
    {
        return self::MATRIX;
    }
}
