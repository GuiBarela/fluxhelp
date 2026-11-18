@php
    $money = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $dateClass = fn (?string $urgency) => match ($urgency) {
        'vencido' => 'font-semibold text-red-600',
        'proximo' => 'font-semibold text-amber-600',
        default => 'text-gray-700',
    };
@endphp

<x-inventory-layout title="Contratos" :action="route('contracts.create')" action-label="+ Novo contrato">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <form method="GET" class="flex flex-wrap items-center gap-3">
            <input name="q" type="search" value="{{ request('q') }}" placeholder="Buscar por contrato ou fornecedor" aria-label="Buscar" class="form-control max-w-md">
            <button class="btn-secondary">Buscar</button>
        </form>
        @if ($monthlyTotal > 0)
            <p class="text-sm text-gray-600">Contratos vigentes: <b>{{ $money($monthlyTotal) }}</b> por mês</p>
        @endif
    </div>

    <section class="card overflow-hidden rounded-lg">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Contrato</th>
                        <th class="px-4 py-3">Tipo</th>
                        <th class="px-4 py-3">Valor mensal</th>
                        <th class="px-4 py-3">Vigência</th>
                        <th class="px-4 py-3">Renovação</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($contracts as $contract)
                        @php($deadline = $contract->noticeDeadline())
                        <tr class="align-top hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <div class="font-medium text-gray-900">{{ $contract->name }}</div>
                                <div class="text-xs text-gray-500">{{ $contract->supplier }}@if ($contract->contact) · {{ $contract->contact }}@endif</div>
                            </td>
                            <td class="px-4 py-3 text-gray-700">{{ $contract->kindLabel() }}</td>
                            <td class="px-4 py-3 whitespace-nowrap text-gray-700">{{ $contract->monthly_value !== null ? $money($contract->monthly_value) : '—' }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="text-gray-500">{{ $contract->starts_at?->format('d/m/Y') ?? '…' }} até</span>
                                <span class="{{ $dateClass(\App\Models\Domain::urgency($contract->ends_at)) }}">{{ $contract->ends_at?->format('d/m/Y') ?? 'indeterminado' }}</span>
                            </td>
                            <td class="px-4 py-3 text-gray-700">
                                @if ($contract->auto_renew)
                                    Automática
                                    @if ($deadline)
                                        <div class="text-xs {{ $dateClass(\App\Models\Domain::urgency($deadline)) }}">cancelar até {{ $deadline->format('d/m/Y') }}</div>
                                    @endif
                                @else
                                    <span class="text-gray-400">Manual</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right"><a href="{{ route('contracts.edit', $contract) }}" class="link">Editar</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">Nenhum contrato cadastrado. Ex.: link de internet, outsourcing de impressão, suporte do ERP.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="border-t border-gray-100 px-5 py-2 text-xs text-gray-500">
            Com renovação automática, a TI é avisada por e-mail antes do prazo para cancelar (fim do contrato menos o aviso prévio) e antes do fim.
        </p>
    </section>
</x-inventory-layout>
