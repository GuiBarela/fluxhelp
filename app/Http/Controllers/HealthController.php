<?php

namespace App\Http\Controllers;

use App\Support\Health;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    /**
     * Responde 200 quando banco, agendador e fila estão funcionando, ou 503 com o que falhou.
     * Não exige login e não mostra dados do cliente: serve para o monitor de disponibilidade.
     */
    public function __invoke(): JsonResponse
    {
        $checks = Health::checks();
        $healthy = ! in_array(false, $checks, true);

        return response()->json([
            'status' => $healthy ? 'ok' : 'falha',
            'verificacoes' => array_map(fn (bool $ok) => $ok ? 'ok' : 'falha', $checks),
        ], $healthy ? 200 : 503)->header('Cache-Control', 'no-store');
    }
}
