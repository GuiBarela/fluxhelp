<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_process_id', 'title', 'link', 'done_at', 'done_by', 'sort'])]
class EmployeeProcessItem extends Model
{
    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    public function process(): BelongsTo
    {
        return $this->belongsTo(EmployeeProcess::class, 'employee_process_id');
    }

    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }
}
