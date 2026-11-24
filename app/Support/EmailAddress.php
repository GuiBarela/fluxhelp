<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Normaliza endereços de e-mail digitados ou importados.
 *
 * Caso real: alguém digitou "spsgestão.com.br" (com til) num campo de e-mail; o navegador converteu o
 * domínio para o formato da internet ("xn--spsgesto-xza.com.br") e ele ficou assim no cadastro.
 * Aqui o formato "xn--" volta a ser texto, os acentos saem ("empresão" → "empresao"),
 * e tudo fica em minúsculas e sem espaços.
 */
class EmailAddress
{
    public static function normalize(?string $email): ?string
    {
        if ($email === null) {
            return null;
        }

        $email = trim($email);
        if ($email === '' || ! str_contains($email, '@')) {
            return $email === '' ? $email : Str::lower($email);
        }

        [$local, $domain] = explode('@', $email, 2);

        // Domínio no formato da internet (xn--...): volta para texto antes de tirar os acentos.
        if (str_contains(Str::lower($domain), 'xn--') && function_exists('idn_to_utf8')) {
            $decoded = idn_to_utf8($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if (is_string($decoded) && $decoded !== '') {
                $domain = $decoded;
            }
        }

        return Str::lower(Str::ascii($local).'@'.Str::ascii($domain));
    }
}
