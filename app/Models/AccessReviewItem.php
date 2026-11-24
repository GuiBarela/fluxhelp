<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uma pessoa dentro da revisão: o que ela acessava naquele momento e a decisão do gestor. */
#[Fillable(['access_review_id', 'user_id', 'permissions', 'decision', 'comment'])]
class AccessReviewItem extends Model
{
    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(AccessReview::class, 'access_review_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
