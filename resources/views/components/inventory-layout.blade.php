{{-- Layout comum das páginas de inventário: título + abas + conteúdo. --}}
@props(['title', 'action' => null, 'actionLabel' => null])

<x-app-layout>
    <x-slot name="title">{{ $title }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Inventário de TI</h2>
                <p class="mt-1 text-sm text-gray-500">Equipamentos, consumíveis e infraestrutura.</p>
            </div>
            @if ($action)
                <a href="{{ $action }}" class="btn-primary">{{ $actionLabel }}</a>
            @endif
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @include('inventory._tabs')
            {{ $slot }}
        </div>
    </div>
</x-app-layout>
