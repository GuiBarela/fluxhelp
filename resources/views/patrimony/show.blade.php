@php
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
@endphp

<x-app-layout>
    <x-slot name="title">{{ $asset->tag }} {{ $asset->name }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <a href="{{ route('patrimony.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Patrimônio</a>
                <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight"><span class="text-gray-400">{{ $asset->tag }}</span> {{ $asset->name }}</h2>
                <div class="mt-2 flex gap-2"><span class="badge {{ $asset->badgeClasses() }}">{{ $asset->statusLabel() }}</span><span class="text-sm text-gray-600">{{ $asset->categoryLabel() }}</span></div>
            </div>
            @if ($manages)<a href="{{ route('patrimony.edit', $asset) }}" class="btn-secondary">Editar</a>@endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto grid gap-6 px-4 sm:px-6 lg:grid-cols-2 lg:px-8">
            <section class="card rounded-lg p-5">
                <h3 class="mb-3 font-semibold text-gray-800">Dados</h3>
                <dl class="space-y-2 text-sm">
                    @foreach (array_filter([
                        'Local' => $asset->location,
                        'Setor' => $asset->sector?->name ?? 'Uso comum',
                        'Responsável' => $asset->employee?->name,
                        'Marca / modelo' => collect([$asset->brand, $asset->model])->filter()->join(' ') ?: null,
                        'Nº de série' => $asset->serial_number,
                        'Compra' => collect([$asset->purchase_date?->format('d/m/Y'), $asset->purchase_value !== null ? $brl($asset->purchase_value) : null])->filter()->join(' · ') ?: null,
                        'Garantia até' => $asset->warranty_until ? $asset->warranty_until->format('d/m/Y').($asset->warranty_until->isPast() ? ' (vencida)' : '') : null,
                    ]) as $label => $value)
                        <div class="flex justify-between gap-4"><dt class="text-gray-500">{{ $label }}</dt><dd class="text-right text-gray-900">{{ $value }}</dd></div>
                    @endforeach
                </dl>
                @if ($asset->notes)<p class="mt-4 whitespace-pre-line border-t border-gray-100 pt-3 text-sm text-gray-700">{{ $asset->notes }}</p>@endif
            </section>

            <section class="card rounded-lg p-5">
                <h3 class="mb-3 font-semibold text-gray-800">Histórico</h3>
                <ol class="space-y-2 text-sm">
                    @foreach ($asset->events as $e)
                        <li><span class="text-gray-500">{{ $e->created_at->format('d/m/Y H:i') }}</span> · {{ $e->description }} <span class="text-xs text-gray-400">({{ $e->user?->name ?? 'sistema' }})</span></li>
                    @endforeach
                </ol>
            </section>
        </div>
    </div>
</x-app-layout>
