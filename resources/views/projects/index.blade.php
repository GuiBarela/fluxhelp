@php
    use App\Models\Project;
@endphp

<x-app-layout>
    <x-slot name="title">Projetos</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Projetos e iniciativas</h2>
                <p class="mt-1 text-sm text-gray-500">Cada projeto numa linha: responsável, marcos, prazo e situação.</p>
            </div>
            @if ($manages)<a href="{{ route('projects.create') }}" class="btn-primary">+ Novo projeto</a>@endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-3 gap-4">
                @foreach (Project::HEALTH as $key => [$label, $color])
                    <div class="card flex items-center gap-3 rounded-lg p-4">
                        <span class="h-3 w-3 rounded-full {{ $color }}"></span>
                        <span class="text-sm text-gray-600">{{ $label }}</span>
                        <span class="ms-auto text-2xl font-semibold tabular-nums text-gray-900">{{ $health[$key] ?? 0 }}</span>
                    </div>
                @endforeach
            </div>

            <form method="GET" class="flex flex-wrap gap-2">
                <select name="situacao" class="form-control w-auto" onchange="this.form.submit()" aria-label="Situação">
                    <option value="abertos">Em aberto</option>
                    @foreach (Project::STATUSES as $key => [$label])<option value="{{ $key }}" @selected(request('situacao') === $key)>{{ $label }}</option>@endforeach
                    <option value="todos" @selected(request('situacao') === 'todos')>Todos</option>
                </select>
                <select name="setor" class="form-control w-auto" onchange="this.form.submit()" aria-label="Setor">
                    <option value="">Todos os setores</option>
                    @foreach ($sectors as $s)<option value="{{ $s->id }}" @selected((string) request('setor') === (string) $s->id)>{{ $s->name }}</option>@endforeach
                </select>
            </form>

            <div class="card overflow-hidden rounded-lg">
                <ul class="divide-y divide-gray-100">
                    @forelse ($projects as $p)
                        @php
                            $h = $p->effectiveHealth();
                            $pct = $p->progress();
                            $next = $p->milestones->whereNull('done_at')->first();
                        @endphp
                        <li>
                            <a href="{{ route('projects.show', $p) }}" class="grid items-center gap-3 px-5 py-3 hover:bg-gray-50 sm:grid-cols-[auto_1fr_10rem_9rem_7rem]">
                                <span class="h-3 w-3 rounded-full {{ Project::HEALTH[$h][1] }}" title="{{ Project::HEALTH[$h][0] }}"></span>
                                <span class="min-w-0">
                                    <span class="block truncate font-medium text-gray-900">{{ $p->name }}</span>
                                    <span class="block truncate text-xs text-gray-500">
                                        {{ $p->owner?->name ?? 'sem responsável' }}{{ $p->sector ? " · {$p->sector->name}" : '' }}
                                        @if ($next) · próximo: {{ $next->title }}{{ $next->due_on ? ' ('.$next->due_on->format('d/m').')' : '' }}@endif
                                    </span>
                                </span>
                                <span class="flex items-center gap-2">
                                    @if ($pct !== null)
                                        <span class="h-1.5 flex-1 overflow-hidden rounded-full bg-gray-200"><span class="block h-1.5 bg-indigo-500" style="width: {{ $pct }}%"></span></span>
                                        <span class="text-xs tabular-nums text-gray-500">{{ $pct }}%</span>
                                    @endif
                                </span>
                                <span @class(['text-sm tabular-nums', 'font-semibold text-red-600' => $p->isOpen() && $p->due_on?->lt(today()), 'text-gray-600' => ! ($p->isOpen() && $p->due_on?->lt(today()))])>{{ $p->due_on ? 'até '.$p->due_on->format('d/m/Y') : 'sem prazo' }}</span>
                                <span class="badge justify-self-start {{ $p->statusClasses() }}">{{ $p->statusLabel() }}</span>
                            </a>
                        </li>
                    @empty
                        <li class="px-5 py-12 text-center text-sm text-gray-500">Nenhum projeto aqui.</li>
                    @endforelse
                </ul>
            </div>
            <p class="text-xs text-gray-500">Projeto marcado como “no prazo” aparece em amarelo sozinho quando um marco ou o prazo final passa da data.</p>
        </div>
    </div>
</x-app-layout>
