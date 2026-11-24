<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Versão de uma política: texto e/ou arquivo, o que mudou e quem aceitou. */
#[Fillable(['number', 'body', 'file_path', 'file_name', 'changes', 'published_by', 'published_at'])]
class PolicyVersion extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'number' => 'integer'];
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(Policy::class);
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /** Quem aceitou esta versão (com data e IP). */
    public function acceptances(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'policy_acceptances')->withPivot(['accepted_at', 'ip']);
    }
}
