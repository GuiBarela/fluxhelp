<?php

namespace App\Http\Controllers;

use App\Support\GlobalSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Busca geral: a janelinha do Ctrl+K pede JSON; Enter (ou /busca?q=) abre a página com mais resultados. */
class GlobalSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse|View
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $term = (string) $request->input('q', '');

        if ($request->wantsJson()) {
            return response()->json(['groups' => GlobalSearch::run($request->user(), $term, 5)]);
        }

        return view('search.index', ['term' => $term, 'groups' => GlobalSearch::run($request->user(), $term, 20)]);
    }
}
