<?php

namespace App\Support;

use App\Enums\Permission;
use App\Models\Asset;
use App\Models\CompanyDeadline;
use App\Models\Employee;
use App\Models\KnowledgeArticle;
use App\Models\PurchaseRequest;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Busca geral (Ctrl+K): páginas do menu, chamados, pessoas/ramais, artigos, equipamentos e vencimentos.
 * Cada grupo só aparece para quem pode ver aquilo — a mesma regra das telas.
 */
class GlobalSearch
{
    /**
     * @return list<array{group: string, items: list<array{title: string, subtitle: ?string, url: string, badge: ?string}>}>
     */
    public static function run(User $user, string $term, int $perGroup = 5): array
    {
        $term = trim(Str::limit($term, 100, ''));
        if (mb_strlen($term) < 2 && ! ctype_digit($term)) {
            return [];
        }

        $groups = [
            'Páginas' => self::pages($user, $term, $perGroup),
            'Chamados' => self::tickets($user, $term, $perGroup),
            'Pessoas e ramais' => self::people($user, $term, $perGroup),
            'Base de conhecimento' => self::articles($user, $term, $perGroup),
            'Equipamentos' => self::assets($user, $term, $perGroup),
            'Vencimentos da empresa' => self::deadlines($user, $term, $perGroup),
            'Solicitações de compra' => self::purchases($user, $term, $perGroup),
        ];

        return collect($groups)->filter()->map(fn ($items, $group) => ['group' => $group, 'items' => $items])->values()->all();
    }

    private static function normalize(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }

    /** Itens do menu cujo nome combina (ex.: "custos" → Custos de TI). */
    private static function pages(User $user, string $term, int $limit): array
    {
        $needle = self::normalize($term);

        return collect(NavigationMenu::sections($user, withCounts: false))
            ->flatMap(fn ($items, $section) => array_map(fn ($i) => [$i[0], $i[1], $section], $items))
            ->filter(fn ($i) => str_contains(self::normalize($i[0]), $needle))
            ->take($limit)
            ->map(fn ($i) => ['title' => $i[0], 'subtitle' => $i[2] !== '' ? $i[2] : null, 'url' => route($i[1]), 'badge' => null])
            ->values()->all();
    }

    /** Pelo número (#42, 00042, 42) ou pelo título. */
    private static function tickets(User $user, string $term, int $limit): array
    {
        $number = ltrim(ltrim($term, '#'), '0');

        return Ticket::query()->visibleTo($user)
            ->where(fn ($q) => $q->whereContains('title', $term)
                ->when(ctype_digit($number) && $number !== '', fn ($q) => $q->orWhere('id', (int) $number)))
            ->with('requester:id,name')
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [ctype_digit($number) && $number !== '' ? (int) $number : 0])
            ->latest('id')
            ->limit($limit)
            ->get(['id', 'title', 'status', 'requester_id'])
            ->map(fn (Ticket $t) => [
                'title' => "{$t->number} · {$t->title}",
                'subtitle' => $t->requester?->name,
                'url' => route('tickets.show', $t),
                'badge' => $t->status->label(),
            ])->all();
    }

    private static function people(User $user, string $term, int $limit): array
    {
        if (! $user->hasPermission(Permission::EmployeesView)) {
            return [];
        }

        return Employee::active()->with('sector:id,name')
            ->where(fn ($q) => $q->whereContains('name', $term)->orWhereContains('email', $term)
                ->orWhereContains('extension', $term)->orWhereContains('job_title', $term))
            ->orderBy('name')->limit($limit)
            ->get(['id', 'name', 'email', 'extension', 'job_title', 'sector_id'])
            ->map(fn (Employee $e) => [
                'title' => $e->name,
                'subtitle' => collect([$e->job_title, $e->sector?->name, $e->email])->filter()->join(' · ') ?: null,
                'url' => route('employees.index', ['q' => $e->name]),
                'badge' => $e->extension ? "Ramal {$e->extension}" : null,
            ])->all();
    }

    private static function articles(User $user, string $term, int $limit): array
    {
        return KnowledgeArticle::query()->visibleTo($user)
            ->where(fn ($q) => $q->whereContains('title', $term)->orWhereContains('body', $term))
            ->orderByDesc('helpful')->limit($limit)
            ->get(['id', 'title'])
            ->map(fn (KnowledgeArticle $a) => ['title' => $a->title, 'subtitle' => null, 'url' => route('knowledge.show', $a), 'badge' => null])
            ->all();
    }

    private static function assets(User $user, string $term, int $limit): array
    {
        if (! $user->hasPermission(Permission::Inventory)) {
            return [];
        }

        return Asset::query()->with('employee:id,name')
            ->where(fn ($q) => $q->whereContains('tag', $term)->orWhereContains('name', $term)
                ->orWhereContains('serial_number', $term)->orWhereContains('model', $term))
            ->orderBy('tag')->limit($limit)
            ->get(['id', 'tag', 'name', 'status', 'employee_id'])
            ->map(fn (Asset $a) => [
                'title' => $a->label(),
                'subtitle' => $a->employee?->name,
                'url' => route('assets.show', $a),
                'badge' => $a->status->label(),
            ])->all();
    }

    /** Pelo número (CMP-0007, 7) ou pelo que comprar / fornecedor. */
    private static function purchases(User $user, string $term, int $limit): array
    {
        $number = (int) ltrim(preg_replace('/^cmp-?/i', '', $term), '0');

        return PurchaseRequest::query()->visibleTo($user)
            ->where(fn ($q) => $q->whereContains('title', $term)->orWhereContains('supplier', $term)
                ->when(preg_match('/^(cmp-?)?\d+$/i', $term) && $number > 0, fn ($q) => $q->orWhere('id', $number)))
            ->with('sector:id,name')
            ->latest('id')->limit($limit)
            ->get(['id', 'title', 'status', 'sector_id'])
            ->map(fn (PurchaseRequest $p) => [
                'title' => "{$p->number} · {$p->title}",
                'subtitle' => $p->sector?->name,
                'url' => route('purchases.show', $p),
                'badge' => $p->statusLabel(),
            ])->all();
    }

    private static function deadlines(User $user, string $term, int $limit): array
    {
        $manages = $user->hasPermission(Permission::Deadlines);

        return CompanyDeadline::query()
            ->when(! $manages, fn ($q) => $q->where('responsible_id', $user->id))
            ->where(fn ($q) => $q->whereContains('name', $term)->orWhereContains('issuer', $term))
            ->orderBy('expires_at')->limit($limit)
            ->get()
            ->map(fn (CompanyDeadline $d) => [
                'title' => $d->name,
                'subtitle' => $d->kindLabel(),
                'url' => route('deadlines.edit', $d),
                'badge' => $d->active ? $d->situationLabel() : 'Encerrado',
            ])->all();
    }
}
