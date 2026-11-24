<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ItCosts;
use Illuminate\View\View;

/** Custos de TI (Gestão): quanto a TI custa por mês e por setor, e o que vence nos próximos 90 dias. */
class ItCostController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.costs.index', ItCosts::summary());
    }
}
