<?php

namespace App\Enums;

enum TicketPriority: string
{
    case Baixa = 'baixa';
    case Media = 'media';
    case Alta = 'alta';
    case Urgente = 'urgente';

    public function label(): string
    {
        return match ($this) {
            self::Baixa => 'Baixa',
            self::Media => 'Média',
            self::Alta => 'Alta',
            self::Urgente => 'Urgente',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Baixa => 'bg-gray-100 text-gray-700',
            self::Media => 'bg-sky-100 text-sky-800',
            self::Alta => 'bg-orange-100 text-orange-800',
            self::Urgente => 'bg-red-100 text-red-800',
        };
    }

    /** Prazo de atendimento (SLA) em horas a partir da abertura. */
    public function slaHours(): int
    {
        return match ($this) {
            self::Baixa => 72,
            self::Media => 24,
            self::Alta => 8,
            self::Urgente => 4,
        };
    }

    /** Prazo para a primeira resposta da TI (minutos úteis): o usuário saber que alguém viu. */
    public function firstResponseMinutes(): int
    {
        return match ($this) {
            self::Baixa => 8 * 60,
            self::Media => 4 * 60,
            self::Alta => 60,
            self::Urgente => 30,
        };
    }

    public function firstResponseLabel(): string
    {
        $minutes = $this->firstResponseMinutes();

        return $minutes < 60 ? "{$minutes} min" : ($minutes / 60).'h';
    }

    /** Peso usado para ordenar por prioridade. */
    public function weight(): int
    {
        return match ($this) {
            self::Baixa => 1,
            self::Media => 2,
            self::Alta => 3,
            self::Urgente => 4,
        };
    }
}
