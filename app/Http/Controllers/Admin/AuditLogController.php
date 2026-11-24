<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Registro de auditoria (só administradores): quem mudou o quê e quando, e as entradas no painel. */
class AuditLogController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'usuario' => ['nullable', 'integer'],
            'tipo' => ['nullable', 'string', 'max:60'],
            'evento' => ['nullable', Rule::in(array_keys(AuditLog::EVENTS))],
            'busca' => ['nullable', 'string', 'max:100'],
            'de' => ['nullable', 'date_format:Y-m-d'],
            'ate' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $logs = AuditLog::query()
            ->when($filters['usuario'] ?? null, fn ($q, $u) => $q->where('user_id', $u))
            ->when($filters['tipo'] ?? null, fn ($q, $t) => $q->where('subject_type', $t))
            ->when($filters['evento'] ?? null, fn ($q, $e) => $q->where('event', $e))
            ->when($filters['busca'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->whereContains('subject_label', $s)->orWhereContains('user_name', $s)))
            ->when($filters['de'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $d.' 00:00:00'))
            ->when($filters['ate'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', $d.' 23:59:59'))
            ->latest('created_at')->latest('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.audit.index', [
            'logs' => $logs,
            'filters' => $filters,
            'users' => User::orderBy('name')->get(['id', 'name']),
            'types' => AuditLog::query()->whereNotNull('subject_type')->distinct()->orderBy('subject_type')->pluck('subject_type'),
            'failedToday' => AuditLog::where('event', 'login_falhou')->where('created_at', '>=', today())->count(),
        ]);
    }
}
