<?php

namespace App\Http\Controllers;

use App\Support\SectorSummary;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** "Meu setor": o gestor vê tudo do setor numa tela (a diretoria escolhe o setor). */
class MySectorController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $sectors = SectorSummary::sectorsFor($user);
        abort_if($sectors->isEmpty(), 403);

        $sector = $sectors->firstWhere('id', $request->integer('setor')) ?? $sectors->firstWhere('manager_id', $user->id) ?? $sectors->first();

        return view('my-sector.index', SectorSummary::build($sector, $user) + ['sectors' => $sectors]);
    }
}
