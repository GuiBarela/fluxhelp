@php
    use App\Models\ExpenseClaim;
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $tabs = array_filter([
        'meus' => 'Meus reembolsos',
        'aprovar' => $toDecide || request('ver') === 'aprovar' ? 'Para eu aprovar'.($toDecide ? " ({$toDecide})" : '') : null,
        'pagar' => $toPay !== null ? 'Para pagar'.($toPay ? " ({$toPay})" : '') : null,
        'todos' => $seesAll ? 'Todos' : null,
    ]);
@endphp

<x-app-layout>
    <x-slot name="title">Reembolsos</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Reembolsos</h2>
                <p class="mt-1 text-sm text-gray-500">Gastou do bolso a serviço da empresa? Lance com o comprovante: o gestor aprova e o Financeiro paga.</p>
            </div>
            <a href="{{ route('expenses.create') }}" class="btn-primary">+ Pedir reembolso</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-6xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            <nav class="flex flex-wrap gap-2 border-b border-gray-200 text-sm">
                @foreach ($tabs as $key => $label)
                    <a href="{{ route('expenses.index', ['ver' => $key]) }}" @class(['-mb-px border-b-2 px-3 py-2 font-medium', 'border-indigo-600 text-indigo-700' => $tab === $key, 'border-transparent text-gray-500 hover:text-gray-700' => $tab !== $key])>{{ $label }}</a>
                @endforeach
            </nav>

            @if ($tab === 'pagar' && $toPayAmount)
                <p class="text-sm text-gray-700">Total aprovado aguardando pagamento: <b class="tabular-nums">{{ $brl($toPayAmount) }}</b></p>
            @endif

            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr><th class="px-4 py-3">Reembolso</th><th class="px-4 py-3">Situação</th><th class="px-4 py-3">Aprova</th><th class="px-4 py-3 text-right">Total</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($claims as $c)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3">
                                        <a href="{{ route('expenses.show', $c) }}" class="font-medium text-gray-900 hover:text-indigo-700"><span class="text-gray-400">{{ $c->number }}</span> {{ $c->title }}</a>
                                        <div class="text-xs text-gray-500">{{ $c->requester?->name }}{{ $c->sector ? " · {$c->sector->name}" : '' }} · {{ $c->created_at->format('d/m/Y') }}</div>
                                    </td>
                                    <td class="px-4 py-3"><span class="badge {{ $c->badgeClasses() }}">{{ $c->statusLabel() }}</span></td>
                                    <td class="px-4 py-3 text-gray-700">{{ $c->approver?->name ?? 'Diretoria' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-medium tabular-nums text-gray-900">{{ $brl($c->total) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-4 py-12 text-center text-gray-500">Nada por aqui.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            {{ $claims->links() }}
        </div>
    </div>
</x-app-layout>
