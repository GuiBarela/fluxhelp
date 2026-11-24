<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ServiceReport;
use App\Support\TicketTrends;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Relatório de atendimento: SLA, tempo de solução, satisfação e equipamentos com mais defeitos,
 * por técnico, categoria e setor. Os números vêm de App\Support\ServiceReport.
 */
class ReportController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'de' => ['nullable', 'date_format:Y-m-d'],
            'ate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:de'],
        ]);

        $from = Carbon::parse($filters['de'] ?? now()->startOfMonth())->startOfDay();
        $to = Carbon::parse($filters['ate'] ?? today())->endOfDay();

        return view('admin.reports.index', [
            'from' => $from,
            'to' => $to,
            'monthly' => TicketTrends::monthly(12),
            'satisfactionMonthly' => TicketTrends::satisfactionMonthly(12),
        ] + ServiceReport::build($from, $to));
    }
}
