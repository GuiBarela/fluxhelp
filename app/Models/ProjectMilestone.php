<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Marco de um projeto (entrega intermediária com prazo e responsável). */
#[Fillable(['title', 'responsible_id', 'due_on', 'done_at', 'position'])]
class ProjectMilestone extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['due_on' => 'date', 'done_at' => 'datetime', 'position' => 'integer'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    public function isOverdue(): bool
    {
        return ! $this->done_at && $this->due_on?->lt(today());
    }
}
