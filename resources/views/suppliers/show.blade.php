@php
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $stars = fn ($n) => str_repeat('★', (int) $n).str_repeat('☆', 5 - (int) $n);
@endphp

<x-app-layout>
    <x-slot name="title">{{ $supplier->name }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <a href="{{ route('suppliers.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Fornecedores</a>
                <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $supplier->name }}</h2>
                <p class="mt-1 text-sm text-gray-500">{{ collect([$supplier->category, $supplier->document])->filter()->join(' · ') }}</p>
            </div>
            @if ($manages)<a href="{{ route('suppliers.edit', $supplier) }}" class="btn-secondary">Editar</a>@endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-6xl mx-auto grid gap-6 px-4 sm:px-6 lg:grid-cols-3 lg:px-8">
            <aside class="space-y-6">
                <section class="card rounded-lg p-5">
                    <div class="text-sm text-gray-500">Nota média</div>
                    <div class="mt-1 text-3xl font-semibold text-gray-900">{{ $supplier->scoreLabel() }}</div>
                    @if ($supplier->ratings_avg_delivery !== null)
                        <div class="mt-1 text-xs text-gray-500">prazo {{ number_format((float) $supplier->ratings_avg_delivery, 1, ',', '.') }} · qualidade {{ number_format((float) $supplier->ratings_avg_quality, 1, ',', '.') }}</div>
                    @endif
                </section>
                <section class="card rounded-lg p-5">
                    <h3 class="mb-3 font-semibold text-gray-800">Contato</h3>
                    <dl class="space-y-1.5 text-sm">
                        @foreach (array_filter(['Contato' => $supplier->contact_name, 'Telefone' => $supplier->phone, 'E-mail' => $supplier->email]) as $l => $v)
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ $l }}</dt><dd class="break-all text-right">{{ $v }}</dd></div>
                        @endforeach
                        @if ($supplier->website)<a href="{{ $supplier->website }}" target="_blank" rel="noopener noreferrer" class="link block">{{ $supplier->website }} ↗</a>@endif
                    </dl>
                    @if ($supplier->notes)<p class="mt-3 whitespace-pre-line border-t border-gray-100 pt-3 text-sm text-gray-700">{{ $supplier->notes }}</p>@endif
                </section>
            </aside>

            <div class="space-y-6 lg:col-span-2">
                <section class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Avaliações das entregas</h3>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @forelse ($ratings as $r)
                            <li class="px-5 py-2.5">
                                <div class="flex flex-wrap justify-between gap-2">
                                    <span>Prazo <span class="text-amber-500">{{ $stars($r->delivery) }}</span> · Qualidade <span class="text-amber-500">{{ $stars($r->quality) }}</span></span>
                                    <span class="text-xs text-gray-500">{{ $r->user?->name }} · {{ $r->created_at->format('d/m/Y') }}</span>
                                </div>
                                @if ($r->purchase)<a href="{{ route('purchases.show', $r->purchase_request_id) }}" class="text-xs text-gray-500 hover:text-indigo-700">{{ $r->purchase->title }}</a>@endif
                                @if ($r->comment)<p class="text-gray-700">{{ $r->comment }}</p>@endif
                            </li>
                        @empty
                            <li class="px-5 py-6 text-center text-gray-500">Nenhuma avaliação ainda. Compras avalia ao marcar uma compra como entregue.</li>
                        @endforelse
                    </ul>
                </section>
                <section class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Compras</h3>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @forelse ($purchases as $p)
                            <li class="flex flex-wrap justify-between gap-2 px-5 py-2.5">
                                <a href="{{ route('purchases.show', $p) }}" class="hover:text-indigo-700"><span class="text-gray-400">{{ $p->number }}</span> {{ $p->title }}</a>
                                <span class="text-gray-600">{{ $brl($p->amount()) }} · <span class="badge {{ $p->badgeClasses() }}">{{ $p->statusLabel() }}</span></span>
                            </li>
                        @empty
                            <li class="px-5 py-6 text-center text-gray-500">Nenhuma compra registrada com este fornecedor.</li>
                        @endforelse
                    </ul>
                </section>
            </div>
        </div>
    </div>
</x-app-layout>
