@php
    $me = Auth::user();
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
@endphp

<x-app-layout>
    <x-slot name="title">{{ $claim->number }} {{ $claim->title }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <a href="{{ route('expenses.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Reembolsos</a>
                <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight"><span class="text-gray-400">{{ $claim->number }}</span> {{ $claim->title }}</h2>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-sm"><span class="badge {{ $claim->badgeClasses() }}">{{ $claim->statusLabel() }}</span><b class="tabular-nums text-gray-900">{{ $brl($claim->total) }}</b></div>
            </div>
            @if ($claim->canEdit($me))
                <div class="flex gap-2">
                    <a href="{{ route('expenses.edit', $claim) }}" class="{{ $claim->status === 'devolvido' ? 'btn-primary' : 'btn-secondary' }}">{{ $claim->status === 'devolvido' ? 'Ajustar e reenviar' : 'Editar' }}</a>
                    <form method="POST" action="{{ route('expenses.cancel', $claim) }}" onsubmit="return confirm('Cancelar este reembolso?')">@csrf<button class="btn border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Cancelar</button></form>
                </div>
            @endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-6xl mx-auto grid gap-6 px-4 sm:px-6 lg:grid-cols-3 lg:px-8">
            <div class="space-y-6 lg:col-span-2">
                @if ($claim->canDecide($me))
                    <form method="POST" action="{{ route('expenses.decide', $claim) }}" class="card space-y-3 rounded-lg border-2 border-yellow-300 p-6">
                        @csrf
                        <h3 class="font-semibold text-gray-800">✋ Sua decisão</h3>
                        <p class="text-sm text-gray-600">Confira os comprovantes ao lado. Aprovado, segue para o Financeiro pagar.</p>
                        <textarea name="note" rows="2" maxlength="2000" class="form-control" placeholder="Observação (obrigatória para devolver ou reprovar)">{{ old('note') }}</textarea>
                        <x-input-error :messages="$errors->get('note')" />
                        <div class="flex flex-wrap justify-end gap-2">
                            <button name="decision" value="reprovado" class="btn border border-red-300 bg-white text-red-700 hover:bg-red-50">✕ Reprovar</button>
                            <button name="decision" value="devolvido" class="btn border border-orange-300 bg-white text-orange-700 hover:bg-orange-50">↩ Devolver para ajuste</button>
                            <button name="decision" value="aprovado" class="btn bg-green-600 text-white hover:bg-green-700">✓ Aprovar</button>
                        </div>
                    </form>
                @endif

                @if ($claim->canPay($me))
                    <form method="POST" action="{{ route('expenses.pay', $claim) }}" class="card flex flex-wrap items-end gap-3 rounded-lg border-2 border-sky-300 p-6">
                        @csrf
                        <div><label for="paid_on" class="form-label">Pago em *</label><input id="paid_on" name="paid_on" type="date" value="{{ today()->format('Y-m-d') }}" required class="form-control"></div>
                        <div class="min-w-[12rem] grow"><label for="payment_note" class="form-label">Observação</label><input id="payment_note" name="payment_note" maxlength="255" placeholder="Ex.: PIX, junto com a folha" class="form-control"></div>
                        <button class="btn-primary">💸 Marcar como pago</button>
                        @if ($claim->pix_key)<p class="w-full text-sm text-gray-600">Chave PIX informada: <b>{{ $claim->pix_key }}</b></p>@endif
                    </form>
                @endif

                <section class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 px-5 py-3 text-sm font-semibold uppercase tracking-wide text-gray-500">Gastos</h3>
                    <table class="min-w-full text-sm">
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($claim->items as $i)
                                <tr>
                                    <td class="whitespace-nowrap px-5 py-2 text-gray-500">{{ $i->spent_on->format('d/m/Y') }}</td>
                                    <td class="px-3 py-2 text-gray-600">{{ Str::before($i->categoryLabel(), ' (') }}</td>
                                    <td class="px-3 py-2 text-gray-900">{{ $i->description }}</td>
                                    <td class="whitespace-nowrap px-5 py-2 text-right tabular-nums">{{ $brl($i->amount) }}</td>
                                </tr>
                            @endforeach
                            <tr class="bg-gray-50 font-semibold"><td colspan="3" class="px-5 py-2 text-right">Total</td><td class="px-5 py-2 text-right tabular-nums">{{ $brl($claim->total) }}</td></tr>
                        </tbody>
                    </table>
                </section>
            </div>

            <aside class="space-y-6">
                <section class="card rounded-lg p-5">
                    <h3 class="mb-3 font-semibold text-gray-800">Detalhes</h3>
                    <dl class="space-y-2 text-sm">
                        @foreach (array_filter([
                            'Pedido por' => $claim->requester?->name,
                            'Setor' => $claim->sector?->name,
                            'Enviado em' => $claim->created_at->format('d/m/Y H:i'),
                            'Aprova' => $claim->approver?->name ?? 'Diretoria',
                            'Decidido por' => $claim->decider ? $claim->decider->name.' em '.$claim->decided_at->format('d/m/Y') : null,
                            'Motivo da decisão' => $claim->decision_note,
                            'Pago em' => $claim->paid_on ? $claim->paid_on->format('d/m/Y').($claim->payer ? ' por '.$claim->payer->name : '') : null,
                            'Pagamento' => $claim->payment_note,
                        ]) as $label => $value)
                            <div class="flex justify-between gap-4"><dt class="text-gray-500">{{ $label }}</dt><dd class="text-right text-gray-900">{{ $value }}</dd></div>
                        @endforeach
                    </dl>
                </section>
                <section class="card rounded-lg p-5">
                    <h3 class="mb-3 font-semibold text-gray-800">Comprovantes</h3>
                    @foreach ($claim->attachments as $file)
                        <a href="{{ route('expenses.download', [$claim, $file]) }}" class="link block break-words py-0.5 text-sm">📎 {{ $file->name }}</a>
                    @endforeach
                </section>
            </aside>
        </div>
    </div>
</x-app-layout>
