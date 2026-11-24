<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Artigo da base de conhecimento.
 *  - "publico": todo mundo vê (ex.: "Como configurar a impressora");
 *  - "interno": só a equipe de TI (procedimentos, erros conhecidos dos Problemas).
 */
#[Fillable(['title', 'body', 'audience', 'published', 'category_id', 'problem_id', 'source_ticket_id', 'created_by', 'updated_by'])]
class KnowledgeArticle extends Model
{
    public const AUDIENCES = [
        'publico' => 'Todos (autoatendimento)',
        'interno' => 'Só a equipe de TI',
    ];

    protected $attributes = ['audience' => 'publico', 'published' => true];

    protected function casts(): array
    {
        return ['published' => 'boolean', 'views' => 'integer', 'helpful' => 'integer'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function problem(): BelongsTo
    {
        return $this->belongsTo(Problem::class);
    }

    public function sourceTicket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'source_ticket_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Equipe vê tudo (inclusive rascunhos); os demais, só os públicos publicados. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isStaff() ? $query : $query->where('published', true)->where('audience', 'publico');
    }

    /** Busca por palavras (todas precisam aparecer no título ou no texto). */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $words = collect(preg_split('/\s+/', Str::lower(trim((string) $term))))
            ->filter(fn ($w) => mb_strlen($w) >= 3)
            ->take(6);

        foreach ($words as $word) {
            $query->where(fn (Builder $q) => $q->whereContains('title', $word)->orWhereContains('body', $word));
        }

        return $query;
    }

    /** Sugestões para quem está abrindo um chamado: basta UMA palavra relevante do assunto. */
    public static function suggestionsFor(User $user, string $text, int $limit = 5)
    {
        $stop = ['para', 'como', 'com', 'não', 'nao', 'que', 'meu', 'minha', 'está', 'esta', 'uma', 'por', 'dos', 'das', 'mais', 'sem'];
        $words = collect(preg_split('/[^\pL\pN]+/u', Str::lower($text)))
            ->filter(fn ($w) => mb_strlen($w) >= 4 && ! in_array($w, $stop, true))
            ->unique()->take(6);

        if ($words->isEmpty()) {
            return collect();
        }

        return static::query()->visibleTo($user)->where('published', true)
            ->where(fn (Builder $q) => $words->each(fn ($w) => $q->orWhereContains('title', $w)))
            ->get(['id', 'title', 'audience', 'helpful'])
            // Mais palavras em comum primeiro; depois os que mais resolveram
            ->sortByDesc(fn ($a) => [$words->filter(fn ($w) => str_contains(Str::lower($a->title), $w))->count(), $a->helpful])
            ->take($limit)
            ->values();
    }

    /** Começo do texto, sem quebras, para as listas. */
    public function excerpt(int $length = 160): string
    {
        return Str::limit(preg_replace('/\s+/', ' ', strip_tags($this->body)), $length);
    }
}
