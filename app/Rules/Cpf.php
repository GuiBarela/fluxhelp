<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * CPF válido: 11 dígitos com os dois dígitos verificadores corretos.
 * Aceita com ou sem pontuação (123.456.789-09 ou 12345678909).
 */
class Cpf implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::isValid((string) $value)) {
            $fail('O :attribute não é um CPF válido.');
        }
    }

    public static function isValid(string $value): bool
    {
        // Só aceita dígitos, pontos, hífen e espaços: "123abc" não vira "123".
        if (preg_match('/[^\d.\-\s]/', $value)) {
            return false;
        }

        $digits = self::digits($value);

        // 11 dígitos e não todos iguais (111.111.111-11 passa na conta, mas não existe).
        if (strlen($digits) !== 11 || preg_match('/^(\d)\1{10}$/', $digits)) {
            return false;
        }

        foreach ([9, 10] as $length) {
            $sum = 0;
            for ($i = 0; $i < $length; $i++) {
                $sum += (int) $digits[$i] * ($length + 1 - $i);
            }
            $check = ($sum * 10) % 11 % 10;
            if ($check !== (int) $digits[$length]) {
                return false;
            }
        }

        return true;
    }

    /** "12345678909" ou "123.456.789-09" → "123.456.789-09" */
    public static function format(string $value): string
    {
        $digits = self::digits($value);

        return strlen($digits) === 11
            ? substr($digits, 0, 3).'.'.substr($digits, 3, 3).'.'.substr($digits, 6, 3).'-'.substr($digits, 9, 2)
            : $value;
    }

    private static function digits(string $value): string
    {
        return preg_replace('/\D/', '', $value);
    }
}
