<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

/** Quem criou, alterou, excluiu ou viu a senha de um celular (nunca é alterado). */
#[Fillable(['user_id', 'phone_id', 'label', 'action', 'ip_address'])]
class PhoneLog extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(Request $request, Phone $phone, string $action): self
    {
        return static::create([
            'user_id' => $request->user()->id,
            'phone_id' => $action === 'excluiu' ? null : $phone->id,
            'label' => mb_substr($phone->label(), 0, 255),
            'action' => $action,
            'ip_address' => $request->ip(),
        ]);
    }
}
