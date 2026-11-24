@php
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
@endphp

<x-app-layout>
    <x-slot name="title">Frota</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Frota</h2>
                <p class="mt-1 text-sm text-gray-500">Veículos, quem está com cada um e o que vence: seguro, licenciamento e revisões.</p>
            </div>
            @if ($manages)<a href="{{ route('vehicles.create') }}" class="btn-primary">+ Novo veículo</a>@endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                @foreach ([
                    ['Veículos ativos', $vehicles->where('status', '!=', 'inativo')->count(), null],
                    ['Vencendo em 30 dias', $due->count(), $due->where('overdue', true)->count() ? $due->where('overdue', true)->count().' vencido(s)' : null],
                    ['Multas no ano', $fines->count(), $fines->sum('cost') ? $brl($fines->sum('cost')) : null],
                    ['Gastos no ano', $brl($costYear), 'abastecimento, revisões, multas…'],
                ] as [$label, $value, $hint])
                    <div class="card rounded-lg p-5">
                        <div class="text-sm text-gray-500">{{ $label }}</div>
                        <div class="mt-1 whitespace-nowrap text-2xl font-semibold tabular-nums text-gray-900">{{ $value }}</div>
                        @if ($hint)<div class="text-xs {{ str_contains((string) $hint, 'vencido') ? 'text-red-600' : 'text-gray-400' }}">{{ $hint }}</div>@endif
                    </div>
                @endforeach
            </div>

            @if ($due->isNotEmpty())
                <div class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Vence nos próximos 30 dias</h3>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach ($due as $i)
                            <li class="flex flex-wrap justify-between gap-2 px-5 py-2">
                                <a href="{{ route('vehicles.show', $i['vehicle']) }}" class="hover:text-indigo-700"><b>{{ $i['vehicle']->plate }}</b> {{ $i['vehicle']->model }} — {{ $i['what'] }}</a>
                                <span @class(['font-medium text-red-600' => $i['overdue'], 'text-gray-600' => ! $i['overdue']])>
                                    {{ $i['date'] ? ($i['overdue'] ? 'venceu em ' : 'vence em ').$i['date']->format('d/m/Y') : ($i['overdue'] ? 'km passou do previsto' : 'perto do km') }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="card overflow-hidden rounded-lg">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                        <tr><th class="px-4 py-3">Veículo</th><th class="px-4 py-3">Com quem</th><th class="px-4 py-3 text-right">Km</th><th class="px-4 py-3">Situação</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($vehicles as $v)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3">
                                    <a href="{{ route('vehicles.show', $v) }}" class="font-medium text-gray-900 hover:text-indigo-700">{{ $v->plate }}</a>
                                    <div class="text-xs text-gray-500">{{ collect([$v->brand, $v->model, $v->year, $v->color])->filter()->join(' · ') }}</div>
                                </td>
                                <td class="px-4 py-3 text-gray-700">{{ $v->driver?->name ?? '—' }}<div class="text-xs text-gray-500">{{ $v->sector?->name }}</div></td>
                                <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ number_format($v->km, 0, ',', '.') }}</td>
                                <td class="px-4 py-3"><span class="badge {{ $v->statusClasses() }}">{{ $v->statusLabel() }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-12 text-center text-gray-500">Nenhum veículo cadastrado.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
