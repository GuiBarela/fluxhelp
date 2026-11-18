@php
    use App\Models\License;
    $money = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $dateClass = fn (?string $urgency) => match ($urgency) {
        'vencido' => 'font-semibold text-red-600',
        'proximo' => 'font-semibold text-amber-600',
        default => 'text-gray-700',
    };
@endphp

<x-inventory-layout title="Licenças" :action="route('licenses.create')" action-label="+ Nova licença">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <form method="GET" class="flex flex-wrap items-center gap-3">
            <input name="q" type="search" value="{{ request('q') }}" placeholder="Buscar por nome ou fabricante" aria-label="Buscar" class="form-control max-w-md">
            <button class="btn-secondary">Buscar</button>
        </form>
        @if ($yearlyTotal > 0)
            <p class="text-sm text-gray-600">Assinaturas: <b>{{ $money($yearlyTotal) }}</b> por ano</p>
        @endif
    </div>

    <section class="card overflow-hidden rounded-lg">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Licença</th>
                        <th class="px-4 py-3">Tipo</th>
                        <th class="px-4 py-3">Vagas em uso</th>
                        <th class="px-4 py-3">Valor</th>
                        <th class="px-4 py-3">Vence em</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($licenses as $license)
                        @php($used = $license->seatsUsed())
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <a href="{{ route('licenses.show', $license) }}" class="font-medium text-gray-900 hover:text-indigo-600">{{ $license->name }}</a>
                                @if ($license->vendor)<div class="text-xs text-gray-500">{{ $license->vendor }}</div>@endif
                            </td>
                            <td class="px-4 py-3 text-gray-700">{{ License::KINDS[$license->kind] ?? $license->kind }}</td>
                            <td class="px-4 py-3">
                                @if ($license->seats === null)
                                    <span class="text-gray-700">{{ $used }} <span class="text-xs text-gray-400">(ilimitada)</span></span>
                                @else
                                    <div class="flex items-center gap-2">
                                        <div class="h-2 w-24 overflow-hidden rounded-full bg-gray-200">
                                            <div @class(['h-full', 'bg-red-500' => $license->isFull(), 'bg-indigo-500' => ! $license->isFull()]) style="width: {{ min(100, round($used / max(1, $license->seats) * 100)) }}%"></div>
                                        </div>
                                        <span @class(['font-semibold text-red-600' => $license->isFull(), 'text-gray-700' => ! $license->isFull()])>{{ $used }}/{{ $license->seats }}</span>
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-gray-700">
                                {{ $license->cost !== null ? $money($license->cost).' '.(License::BILLING[$license->billing] ?? '') : '—' }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap {{ $dateClass($license->urgency()) }}">{{ $license->expires_at?->format('d/m/Y') ?? '—' }}</td>
                            <td class="px-4 py-3 text-right"><a href="{{ route('licenses.show', $license) }}" class="link">Abrir</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">Nenhuma licença cadastrada. Comece pelo Office, antivírus ou Windows.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="border-t border-gray-100 px-5 py-2 text-xs text-gray-500">
            Vencimentos em <span class="font-semibold text-amber-600">laranja</span> estão próximos; em <span class="font-semibold text-red-600">vermelho</span> já venceram. A TI recebe aviso por e-mail antes de vencer.
        </p>
    </section>
</x-inventory-layout>
