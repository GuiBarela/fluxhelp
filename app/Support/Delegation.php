<?php

namespace App\Support;

use App\Models\ApprovalDelegation;
use App\Models\User;

/**
 * Substitutos nas aprovações. Quem foi indicado como substituto aprova, no período,
 * tudo o que esperaria a decisão do titular (compras, reembolsos e catálogo de TI).
 */
class Delegation
{
    /**
     * Por quem esta pessoa decide hoje: ela mesma + quem a indicou como substituta.
     *
     * @return list<int>
     */
    public static function actingFor(User $user): array
    {
        return array_values(array_unique([
            $user->id,
            ...ApprovalDelegation::activeOn()->where('delegate_id', $user->id)
                ->whereHas('user', fn ($q) => $q->where('active', true))
                ->pluck('user_id')->map(fn ($id) => (int) $id)->all(),
        ]));
    }

    /** Substituto do titular hoje (se houver e estiver ativo). */
    public static function delegateOf(?User $holder): ?User
    {
        if (! $holder) {
            return null;
        }

        return ApprovalDelegation::activeOn()->where('user_id', $holder->id)->with('delegate')->latest('id')->get()
            ->map->delegate->first(fn ($d) => $d?->active);
    }

    /** O titular decidiria isto? (ou a pessoa é substituta dele hoje) */
    public static function canActAs(User $user, ?int $holderId): bool
    {
        return $holderId !== null && in_array($holderId, self::actingFor($user), true);
    }

    /** "substituindo Fulano" quando quem decidiu é o substituto do titular. */
    public static function note(User $user, ?User $holder): ?string
    {
        return $holder && $holder->id !== $user->id && self::canActAs($user, $holder->id) ? "substituindo {$holder->name}" : null;
    }
}
