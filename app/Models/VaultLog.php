<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

#[Fillable(['user_id', 'email_account_id', 'email', 'action', 'ip_address'])]
class VaultLog extends Model
{
    public const UPDATED_AT = null; // registro de auditoria nunca é alterado

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(Request $request, EmailAccount $account, string $action): self
    {
        return static::create([
            'user_id' => $request->user()->id,
            'email_account_id' => $action === 'excluiu' ? null : $account->id,
            'email' => $account->email,
            'action' => $action,
            'ip_address' => $request->ip(),
        ]);
    }
}
