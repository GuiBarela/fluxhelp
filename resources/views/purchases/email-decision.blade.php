@php
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
@endphp
<x-guest-layout>
    <div class="space-y-4">
        <div>
            <p class="text-xs text-gray-500">Solicitação de compra {{ $purchase->number }}</p>
            <h1 class="text-lg font-semibold text-gray-900">{{ $purchase->title }}</h1>
            <p class="text-sm text-gray-600">
                {{ $purchase->requester?->name ?? '—' }}{{ $purchase->sector ? " · {$purchase->sector->name}" : '' }} · {{ $purchase->urgencyLabel() }}
                @if ($purchase->needed_by) · precisa até {{ $purchase->needed_by->format('d/m/Y') }} @endif
            </p>
        </div>

        @if ($decided)
            <div @class(['rounded-md border p-4 text-sm', 'border-green-200 bg-green-50 text-green-900' => $decided === 'aprovada', 'border-orange-200 bg-orange-50 text-orange-900' => $decided === 'ajuste', 'border-red-200 bg-red-50 text-red-900' => $decided === 'reprovada'])>
                <p class="font-medium">{{ ['aprovada' => '✓ Aprovada e enviada para Compras.', 'ajuste' => '↩ Devolvida para ajuste.', 'reprovada' => '✕ Reprovada.'][$decided] }}</p>
                <p>{{ $purchase->requester?->name ?? 'Quem pediu' }} já foi avisado(a). Obrigado, {{ Str::before($user->name, ' ') }}!</p>
            </div>
        @elseif (! $canDecide)
            <p class="rounded-md border border-gray-200 bg-gray-50 p-4 text-sm text-gray-700">
                Esta solicitação não está mais aguardando a sua decisão (situação atual: <b>{{ $purchase->statusLabel() }}</b>).
            </p>
        @else
            <div class="rounded-md border border-gray-200 p-3 text-sm">
                <p class="whitespace-pre-line text-gray-800">{{ $purchase->justification }}</p>
                <ul class="mt-2 space-y-0.5 text-gray-700">
                    @foreach ($purchase->items as $item)
                        <li>• {{ $item->quantityLabel() }} — {{ $item->description }}{{ $item->total() !== null ? ' · '.$brl($item->total()) : '' }}</li>
                    @endforeach
                </ul>
                <p class="mt-2 font-medium text-gray-900">Total estimado: {{ $brl($purchase->estimated_total) }}</p>
            </div>

            @if ($budget)
                @include('purchases._budget')
            @endif

            <form method="POST" action="{{ $action }}" class="space-y-3">
                @csrf
                <div>
                    <label for="note" class="form-label">Observação (obrigatória para devolver ou reprovar)</label>
                    <textarea id="note" name="note" rows="2" maxlength="5000" class="form-control">{{ old('note') }}</textarea>
                    <x-input-error :messages="$errors->get('note')" class="mt-1" />
                </div>
                <button name="decision" value="aprovada" class="btn w-full bg-green-600 text-white hover:bg-green-700">✓ Aprovar e enviar para Compras</button>
                <div class="grid grid-cols-2 gap-2">
                    <button name="decision" value="ajuste" class="btn border border-orange-300 bg-white text-orange-700 hover:bg-orange-50">↩ Devolver para ajuste</button>
                    <button name="decision" value="reprovada" class="btn border border-red-300 bg-white text-red-700 hover:bg-red-50">✕ Reprovar</button>
                </div>
            </form>
        @endif

        <p class="text-center text-xs text-gray-500">
            <a href="{{ route('purchases.show', $purchase) }}" class="link">Abrir no painel</a> (pede login)
        </p>
    </div>
</x-guest-layout>
