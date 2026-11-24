<?php

namespace App\Http\Controllers;

use App\Support\ExecutivePdf;
use App\Support\ExecutiveSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Painel da diretoria (rotina "diretoria"): a empresa num só lugar, mês a mês. */
class ExecutiveDashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $month = $this->month($request);

        return view('executive.index', ExecutiveSummary::build($month) + [
            'month' => $month,
            'isCurrent' => $month->isSameMonth(now()),
        ]);
    }

    /** O mesmo painel em PDF (o mesmo arquivo que vai no e-mail do dia 1º). */
    public function pdf(Request $request): Response
    {
        $month = $this->month($request);

        return response(ExecutivePdf::render($month), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.ExecutivePdf::filename($month).'"',
        ]);
    }

    /** ?mes=AAAA-MM (até o mês atual); inválido ou ausente = mês atual. */
    private function month(Request $request): Carbon
    {
        $month = now()->startOfMonth();
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->input('mes'))) {
            $chosen = Carbon::createFromFormat('Y-m-d', $request->input('mes').'-01')->startOfDay();
            if ($chosen->lte($month) && $chosen->year >= 2020) {
                $month = $chosen;
            }
        }

        return $month;
    }
}
