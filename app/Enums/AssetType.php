<?php

namespace App\Enums;

enum AssetType: string
{
    case Desktop = 'desktop';
    case Notebook = 'notebook';
    case Monitor = 'monitor';
    case Impressora = 'impressora';
    case Celular = 'celular';
    case Rede = 'rede';
    case Periferico = 'periferico';
    case Licenca = 'licenca';
    case Outro = 'outro';

    public function label(): string
    {
        return match ($this) {
            self::Desktop => 'Desktop',
            self::Notebook => 'Notebook',
            self::Monitor => 'Monitor',
            self::Impressora => 'Impressora',
            self::Celular => 'Celular / Tablet',
            self::Rede => 'Equipamento de rede',
            self::Periferico => 'Periférico',
            self::Licenca => 'Licença de software',
            self::Outro => 'Outro',
        };
    }
}
