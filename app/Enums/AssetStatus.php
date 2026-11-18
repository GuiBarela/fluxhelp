<?php

namespace App\Enums;

enum AssetStatus: string
{
    case EmUso = 'em_uso';
    case Estoque = 'estoque';
    case Manutencao = 'manutencao';
    case Baixado = 'baixado';

    public function label(): string
    {
        return match ($this) {
            self::EmUso => 'Em uso',
            self::Estoque => 'Em estoque',
            self::Manutencao => 'Em manutenção',
            self::Baixado => 'Baixado',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::EmUso => 'bg-green-100 text-green-800',
            self::Estoque => 'bg-blue-100 text-blue-800',
            self::Manutencao => 'bg-amber-100 text-amber-800',
            self::Baixado => 'bg-gray-200 text-gray-600',
        };
    }
}
