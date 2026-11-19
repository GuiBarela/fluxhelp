<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Storage;

/**
 * Identidade visual de cada instalação: nome do produto, nome da empresa cliente,
 * logo e cor principal. Os valores são editados em Administração → Marca e ficam
 * guardados em Setting (com cache).
 */
final class Brand
{
    public const DEFAULT_NAME = 'Fluxhelp';

    public const DEFAULT_COLOR = '#4f46e5';

    public const LOGO_DISK = 'public';

    /** Tons da escala de cores do Tailwind, na ordem usada por palette(). */
    public const SHADES = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

    /** Nome do produto exibido no título das páginas, login, cabeçalho e e-mails. */
    public static function name(): string
    {
        $name = self::setting('marca.produto');

        return filled($name) ? (string) $name : (string) (config('app.name') ?: self::DEFAULT_NAME);
    }

    /** Nome da empresa cliente (opcional). */
    /** Mostra o link "Feito com ..." (padrão: sim; desliga com helpdesk:marca --credito=nao). */
    public static function showsCredit(): bool
    {
        return self::setting('marca.credito') !== false && filled(config('helpdesk.credit.url'));
    }

    public static function company(): ?string
    {
        $company = self::setting('marca.empresa');

        return filled($company) ? (string) $company : null;
    }

    /** Caminho do logo enviado, no disco público, ou null quando usa o logo padrão. */
    public static function logoPath(): ?string
    {
        $path = self::setting('marca.logo');

        return filled($path) ? (string) $path : null;
    }

    public static function logoUrl(): ?string
    {
        $path = self::logoPath();

        return $path ? Storage::disk(self::LOGO_DISK)->url($path) : null;
    }

    /** Cor principal em hexadecimal (#rrggbb). */
    public static function color(): string
    {
        $color = self::setting('marca.cor');

        return is_string($color) && self::isHexColor($color) ? strtolower($color) : self::DEFAULT_COLOR;
    }

    public static function isHexColor(string $value): bool
    {
        return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $value);
    }

    /** Cor do texto sobre a cor principal (preto ou branco, o que tiver mais contraste). */
    public static function contrastColor(?string $hex = null): string
    {
        $luminance = self::luminance(self::toRgb($hex ?? self::color()));

        return (1.05 / ($luminance + 0.05)) >= (($luminance + 0.05) / 0.05) ? '#ffffff' : '#000000';
    }

    /**
     * Escala de tons da cor principal para o modo claro e o escuro.
     * No escuro, os tons claros viram fundos escuros e os de texto ficam mais vivos.
     *
     * @return array{light: array<int, string>, dark: array<int, string>}
     */
    public static function palette(?string $hex = null): array
    {
        $base = self::toRgb($hex ?? self::color());
        $white = [255, 255, 255];
        $black = [0, 0, 0];
        $night = [14, 14, 14];

        $light = [
            self::mix($base, $white, 0.92),
            self::mix($base, $white, 0.84),
            self::mix($base, $white, 0.68),
            self::mix($base, $white, 0.48),
            self::mix($base, $white, 0.25),
            $base,
            self::mix($base, $black, 0.18),
            self::mix($base, $black, 0.34),
            self::mix($base, $black, 0.48),
            self::mix($base, $black, 0.60),
            self::mix($base, $black, 0.75),
        ];

        $dark = [
            self::mix($base, $night, 0.85),
            self::mix($base, $night, 0.78),
            self::mix($base, $night, 0.65),
            self::mix($base, $night, 0.45),
            $light[4],
            $base,
            $light[4],
            $light[3],
            $light[2],
            $light[1],
            $light[0],
        ];

        $format = fn (array $rgb): string => implode(' ', $rgb);

        return [
            'light' => array_combine(self::SHADES, array_map($format, $light)),
            'dark' => array_combine(self::SHADES, array_map($format, $dark)),
        ];
    }

    /** Variáveis CSS que trocam a cor "indigo"/"brand" do Tailwind pela cor da marca. */
    public static function cssVariables(): string
    {
        $palette = self::palette();
        $contrast = implode(' ', self::toRgb(self::contrastColor()));

        $declarations = fn (array $shades): string => collect($shades)
            ->map(fn (string $rgb, int $shade) => "--c-indigo-{$shade}:{$rgb};")
            ->implode('');

        return ':root{'.$declarations($palette['light'])."--brand-contrast:{$contrast};}"
            .'.dark{'.$declarations($palette['dark']).'}';
    }

    private static function setting(string $key): mixed
    {
        try {
            return Setting::get($key);
        } catch (QueryException) {
            return null; // banco ainda sem as tabelas (antes do primeiro migrate)
        }
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function toRgb(string $hex): array
    {
        $value = hexdec(ltrim($hex, '#'));

        return [($value >> 16) & 255, ($value >> 8) & 255, $value & 255];
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $from
     * @param  array{0: int, 1: int, 2: int}  $to
     * @return array{0: int, 1: int, 2: int}
     */
    private static function mix(array $from, array $to, float $weight): array
    {
        return array_map(fn (int $a, int $b) => (int) round($a + ($b - $a) * $weight), $from, $to);
    }

    /** @param  array{0: int, 1: int, 2: int}  $rgb */
    private static function luminance(array $rgb): float
    {
        [$r, $g, $b] = array_map(function (int $channel) {
            $c = $channel / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
