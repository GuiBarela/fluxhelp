<?php

namespace App\Support;

use App\Enums\SubscriptionStatus;
use App\Models\Setting;
use App\Models\User;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Assinatura do cliente: situação (teste, pendente, somente leitura, bloqueada), plano e limite de técnicos.
 *
 * Quem define é o painel central de cobrança, pelo comando helpdesk:assinatura. Instalação sem
 * nada definido fica "Ativa" e sem limite.
 */
class Subscription
{
    public const STATUS_KEY = 'assinatura.situacao';

    public const PLAN_KEY = 'assinatura.plano';

    public const LIMIT_KEY = 'assinatura.tecnicos';

    public const TRIAL_ENDS_KEY = 'assinatura.teste_ate';

    public const DUE_DATE_KEY = 'assinatura.vencimento';

    public const PAYMENT_URL_KEY = 'assinatura.link_pagamento';

    public static function status(): SubscriptionStatus
    {
        return SubscriptionStatus::tryFrom((string) self::setting(self::STATUS_KEY)) ?? SubscriptionStatus::Ativa;
    }

    public static function plan(): ?string
    {
        return self::setting(self::PLAN_KEY);
    }

    /** Máximo de técnicos (quem atende chamados, incluindo administradores); null = sem limite. */
    public static function technicianLimit(): ?int
    {
        $limit = self::setting(self::LIMIT_KEY);

        return is_numeric($limit) && (int) $limit > 0 ? (int) $limit : null;
    }

    public static function trialEndsAt(): ?Carbon
    {
        return self::date(self::TRIAL_ENDS_KEY);
    }

    /** Vencimento da cobrança em aberto (situações pendente, leitura e bloqueada). */
    public static function dueDate(): ?Carbon
    {
        return self::date(self::DUE_DATE_KEY);
    }

    /** Link da cobrança em aberto (fatura do Asaas), mostrado só aos administradores. */
    public static function paymentUrl(): ?string
    {
        $url = self::setting(self::PAYMENT_URL_KEY);

        return is_string($url) && str_starts_with($url, 'https://') ? $url : null;
    }

    public static function allowsChanges(): bool
    {
        return self::status()->allowsChanges();
    }

    public static function technicianCount(): int
    {
        return User::query()->staff()->count();
    }

    /**
     * Executa a alteração e desfaz tudo se ela aumentar o número de técnicos além do limite do plano.
     * Quem já passou do limite (ex.: plano rebaixado) continua; só não entra mais ninguém.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     *
     * @throws ValidationException
     */
    public static function guardTechnicians(Closure $change, string $errorKey): mixed
    {
        $limit = self::technicianLimit();

        if ($limit === null) {
            return $change();
        }

        return DB::transaction(function () use ($change, $limit, $errorKey) {
            $before = self::technicianCount();
            $result = $change();
            $after = self::technicianCount();

            if ($after > $limit && $after > $before) {
                throw ValidationException::withMessages([
                    $errorKey => "O plano permite até {$limit} técnicos (pessoas que atendem chamados, incluindo administradores) e esta alteração deixaria {$after}. Nada foi salvo. Para ter mais técnicos, fale com o suporte para trocar de plano.",
                ]);
            }

            return $result;
        });
    }

    private static function date(string $key): ?Carbon
    {
        $value = self::setting($key);

        try {
            return filled($value) ? Carbon::parse($value)->startOfDay() : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function setting(string $key): mixed
    {
        try {
            return Setting::get($key);
        } catch (Throwable) {
            return null; // antes do primeiro migrate
        }
    }
}
