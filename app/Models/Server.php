<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['hostname', 'ip_address', 'operating_system', 'roles', 'domain', 'kind', 'status', 'location', 'specs', 'notes'])]
class Server extends Model
{
    public const KINDS = ['fisico' => 'Físico', 'vm' => 'Máquina virtual', 'nuvem' => 'Nuvem'];

    public const STATUSES = ['online' => 'Online', 'manutencao' => 'Manutenção', 'desativado' => 'Desativado'];

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusClasses(): string
    {
        return match ($this->status) {
            'online' => 'bg-green-100 text-green-800',
            'manutencao' => 'bg-amber-100 text-amber-800',
            default => 'bg-gray-200 text-gray-600',
        };
    }
}
