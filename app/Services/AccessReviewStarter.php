<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\AccessReview;
use App\Models\Sector;
use App\Models\User;
use App\Notifications\AccessReviewNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Abre a revisão de acessos do trimestre: uma por setor com pessoas ativas (feita pelo gestor do
 * setor, ou pelos administradores se não houver gestor) e uma dos administradores do painel.
 * Não duplica: setor que já tem revisão no período fica de fora.
 */
class AccessReviewStarter
{
    /** Dias para concluir. */
    public const DAYS_TO_COMPLETE = 15;

    public static function periodFor(Carbon $date): string
    {
        return $date->year.'-T'.$date->quarter;
    }

    /** @return Collection<int, AccessReview> revisões criadas */
    public function start(?Carbon $date = null): Collection
    {
        $date ??= now();
        $period = self::periodFor($date);
        $created = collect();

        $groups = Sector::with(['manager', 'users' => fn ($q) => $q->where('active', true)->whereNotIn('role', Role::adminValues())])
            ->get()
            ->filter(fn (Sector $s) => $s->users->isNotEmpty())
            ->map(fn (Sector $s) => [
                'sector' => $s,
                'reviewer' => $s->manager?->active ? $s->manager : null,
                'users' => $s->users,
            ])
            ->push([
                'sector' => null,
                'reviewer' => null,
                'users' => User::admins()->get(),
            ]);

        foreach ($groups as $group) {
            if ($group['users']->isEmpty()) {
                continue;
            }

            $review = DB::transaction(function () use ($group, $period, $date) {
                $exists = AccessReview::where('period', $period)
                    ->where(fn ($q) => $group['sector'] ? $q->where('sector_id', $group['sector']->id) : $q->whereNull('sector_id'))
                    ->exists();
                if ($exists) {
                    return null;
                }

                $review = AccessReview::create([
                    'period' => $period,
                    'sector_id' => $group['sector']?->id,
                    // Gestor não revisa o próprio acesso sozinho: se ele é do setor, a revisão vai para os administradores.
                    'reviewer_id' => $group['reviewer'] && ! $group['users']->contains($group['reviewer']) ? $group['reviewer']->id : null,
                    'due_at' => $date->copy()->addDays(self::DAYS_TO_COMPLETE)->toDateString(),
                ]);

                foreach ($group['users'] as $user) {
                    $review->items()->create([
                        'user_id' => $user->id,
                        'permissions' => array_map(fn (Permission $p) => $p->label(), $user->permissions()),
                    ]);
                }

                return $review;
            });

            if ($review) {
                $created->push($review);
                $this->notify($review);
            }
        }

        return $created;
    }

    private function notify(AccessReview $review): void
    {
        $to = $review->reviewer ? collect([$review->reviewer]) : User::admins()->get();

        try {
            Notification::send($to, new AccessReviewNotification($review));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
