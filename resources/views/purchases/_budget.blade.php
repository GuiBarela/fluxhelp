{{-- Orçamento do setor no ano. Recebe $budget (PurchaseWorkflow::budgetUsage) e $purchase. --}}
@php
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $pending = $purchase->status === 'aguardando_aprovacao';
    $after = $budget['amount'] > 0 ? round(($budget['spent'] + ($pending ? $purchase->amount() : 0)) / $budget['amount'] * 100, 1) : null;
    $pct = min(100, (float) $budget['pct']);
    $color = $budget['pct'] >= 100 ? 'bg-red-500' : ($budget['pct'] >= 80 ? 'bg-amber-500' : 'bg-green-500');
@endphp
<div class="rounded-md border border-gray-200 bg-gray-50 p-3 text-sm">
    <div class="flex flex-wrap justify-between gap-2">
        <span class="font-medium text-gray-800">Orçamento de compras · {{ $purchase->sector?->name }} · {{ $budget['budget']->year }}</span>
        <span class="tabular-nums text-gray-700">{{ $brl($budget['spent']) }} de {{ $brl($budget['amount']) }} ({{ number_format((float) $budget['pct'], 1, ',', '.') }}%)</span>
    </div>
    <div class="mt-2 h-2 overflow-hidden rounded-full bg-gray-200">
        <div class="h-2 {{ $color }}" style="width: {{ $pct }}%"></div>
    </div>
    @if ($pending && $after !== null)
        <p @class(['mt-2 text-xs', 'font-medium text-red-700' => $after >= 100, 'text-amber-700' => $after >= 80 && $after < 100, 'text-gray-600' => $after < 80])>
            Aprovando esta compra ({{ $brl($purchase->amount()) }}), o setor passa a usar <b>{{ number_format($after, 1, ',', '.') }}%</b> do orçamento do ano.
        </p>
    @elseif ($budget['pending'] > 0)
        <p class="mt-2 text-xs text-gray-600">Aguardando aprovação no setor: {{ $brl($budget['pending']) }}.</p>
    @endif
</div>
