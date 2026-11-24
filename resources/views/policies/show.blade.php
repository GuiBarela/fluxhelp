<x-app-layout>
    <x-slot name="title">{{ $policy->title }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <a href="{{ route('policies.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Políticas e documentos</a>
                <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $policy->title }}</h2>
                <p class="mt-1 text-sm text-gray-500">{{ $policy->categoryLabel() }}@if ($current) · versão {{ $current->number }} de {{ $current->published_at->format('d/m/Y') }}@endif</p>
            </div>
            @if ($manages)
                <div class="flex gap-2">
                    <a href="{{ route('policies.edit', $policy) }}" class="btn-secondary">Editar</a>
                    <a href="{{ route('policies.edit', [$policy, 'nova_versao' => 1]) }}" class="btn-primary">Publicar nova versão</a>
                </div>
            @endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            <article class="card rounded-lg p-6">
                @if ($policy->summary)<p class="mb-4 text-sm text-gray-600">{{ $policy->summary }}</p>@endif
                @if ($current?->changes && $current->number > 1)
                    <p class="mb-4 rounded-md bg-sky-50 px-3 py-2 text-sm text-sky-900"><b>O que mudou na versão {{ $current->number }}:</b> {{ $current->changes }}</p>
                @endif
                @if ($current?->body)
                    <div class="whitespace-pre-line text-base leading-relaxed text-gray-800">{{ $current->body }}</div>
                @endif
                @if ($current?->file_path)
                    <a href="{{ route('policies.download', [$policy, $current]) }}" class="btn-secondary mt-4">📄 Baixar {{ $current->file_name }}</a>
                @endif

                @if ($policy->requires_acceptance && $current)
                    <div class="mt-6 border-t border-gray-100 pt-4">
                        @if ($myAcceptance)
                            <p class="text-sm text-green-700">✓ Você aceitou esta versão em {{ \Illuminate\Support\Carbon::parse($myAcceptance->accepted_at)->format('d/m/Y H:i') }}.</p>
                        @else
                            <form method="POST" action="{{ route('policies.accept', $policy) }}" class="flex flex-wrap items-center gap-3">
                                @csrf
                                <button class="btn-primary">Li e concordo</button>
                                <span class="text-xs text-gray-500">Fica registrado com data e hora, para a versão {{ $current->number }}.</span>
                            </form>
                        @endif
                    </div>
                @endif
            </article>

            @if ($stats && $policy->requires_acceptance)
                @php
                    $pct = $stats['total'] ? round($stats['accepted']->count() / $stats['total'] * 100) : 0;
                @endphp
                <section class="card rounded-lg p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h3 class="font-semibold text-gray-800">Aceites da versão {{ $current->number }}</h3>
                            <p class="text-sm text-gray-600">{{ $stats['accepted']->count() }} de {{ $stats['total'] }} ({{ $pct }}%)</p>
                        </div>
                        @if ($stats['pending']->isNotEmpty())
                            <form method="POST" action="{{ route('policies.remind', $policy) }}" onsubmit="return confirm('Enviar lembrete para as {{ $stats['pending']->count() }} pessoa(s) que ainda não aceitaram?')">
                                @csrf
                                <button class="btn-secondary">Lembrar quem falta ({{ $stats['pending']->count() }})</button>
                            </form>
                        @endif
                    </div>
                    <div class="mt-3 h-2 overflow-hidden rounded-full bg-gray-200"><div class="h-2 bg-green-500" style="width: {{ $pct }}%"></div></div>
                    <div class="mt-5 grid gap-6 sm:grid-cols-2">
                        <div>
                            <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Faltam aceitar</h4>
                            @forelse ($stats['pending'] as $u)
                                <div class="flex justify-between py-0.5 text-sm"><span>{{ $u->name }}</span><span class="text-xs text-gray-400">{{ $u->sector?->name }}</span></div>
                            @empty
                                <p class="text-sm text-green-700">Todos aceitaram. ✓</p>
                            @endforelse
                        </div>
                        <div>
                            <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Aceitaram</h4>
                            @foreach ($stats['accepted'] as [$u, $at])
                                <div class="flex justify-between py-0.5 text-sm"><span>{{ $u->name }}</span><span class="text-xs text-gray-400">{{ \Illuminate\Support\Carbon::parse($at)->format('d/m H:i') }}</span></div>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif

            @if ($policy->versions->count() > 1)
                <section class="card rounded-lg p-6">
                    <h3 class="mb-3 font-semibold text-gray-800">Versões</h3>
                    <ul class="space-y-1.5 text-sm">
                        @foreach ($policy->versions as $v)
                            <li class="flex flex-wrap justify-between gap-2">
                                <span><b>v{{ $v->number }}</b> · {{ $v->published_at->format('d/m/Y') }} · {{ $v->changes }}</span>
                                <span class="text-xs text-gray-500">
                                    @if ($manages){{ $v->acceptances_count }} aceite(s)@endif
                                    @if ($v->file_path) · <a href="{{ route('policies.download', [$policy, $v]) }}" class="link">arquivo</a>@endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
