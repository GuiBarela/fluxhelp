@php
    use App\Models\Project;
    $h = $project->effectiveHealth();
    $pct = $project->progress();
    $me = Auth::user();
@endphp

<x-app-layout>
    <x-slot name="title">{{ $project->name }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <a href="{{ route('projects.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Projetos</a>
                <h2 class="mt-1 flex items-center gap-2 font-semibold text-xl text-gray-800 leading-tight">
                    <span class="h-3 w-3 shrink-0 rounded-full {{ Project::HEALTH[$h][1] }}" title="{{ Project::HEALTH[$h][0] }}"></span>{{ $project->name }}
                </h2>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-sm text-gray-600">
                    <span class="badge {{ $project->statusClasses() }}">{{ $project->statusLabel() }}</span>
                    {{ $project->owner?->name ?? 'sem responsável' }}{{ $project->sector ? " · {$project->sector->name}" : '' }}
                    @if ($project->due_on) · até {{ $project->due_on->format('d/m/Y') }}@endif
                    @if ($project->budget) · orçamento R$ {{ number_format((float) $project->budget, 2, ',', '.') }}@endif
                </div>
            </div>
            @if ($canEdit)<a href="{{ route('projects.edit', $project) }}" class="btn-secondary">Editar</a>@endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-6xl mx-auto grid gap-6 px-4 sm:px-6 lg:grid-cols-3 lg:px-8">
            <div class="space-y-6 lg:col-span-2">
                @if ($project->description)
                    <section class="card rounded-lg p-6"><div class="whitespace-pre-line text-sm text-gray-800">{{ $project->description }}</div></section>
                @endif

                <section class="card overflow-hidden rounded-lg">
                    <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                        <h3 class="font-semibold text-gray-800">Marcos</h3>
                        @if ($pct !== null)<span class="text-sm text-gray-500">{{ $pct }}% concluído</span>@endif
                    </div>
                    <ul class="divide-y divide-gray-100">
                        @forelse ($project->milestones as $m)
                            <li class="flex items-center gap-3 px-5 py-2.5 text-sm">
                                @if ($m->responsible_id === $me->id || $canEdit)
                                    <form method="POST" action="{{ route('projects.milestones.toggle', $m) }}">@csrf @method('PATCH')
                                        <button class="flex h-5 w-5 items-center justify-center rounded border {{ $m->done_at ? 'border-green-600 bg-green-600 text-white' : 'border-gray-300 hover:border-green-600' }} text-xs" title="{{ $m->done_at ? 'Desfazer' : 'Marcar como feito' }}">{{ $m->done_at ? '✓' : '' }}</button>
                                    </form>
                                @else
                                    <span class="w-5 text-center">{{ $m->done_at ? '✓' : '○' }}</span>
                                @endif
                                <span @class(['flex-1', 'text-gray-400 line-through' => $m->done_at, 'text-gray-900' => ! $m->done_at])>{{ $m->title }}</span>
                                <span class="text-xs text-gray-500">{{ $m->responsible?->name }}</span>
                                <span @class(['w-20 text-right text-xs tabular-nums', 'font-semibold text-red-600' => $m->isOverdue(), 'text-gray-500' => ! $m->isOverdue()])>{{ $m->due_on?->format('d/m/Y') }}</span>
                            </li>
                        @empty
                            <li class="px-5 py-6 text-center text-sm text-gray-500">Nenhum marco definido.</li>
                        @endforelse
                    </ul>
                </section>

                @if ($canEdit)
                    <form method="POST" action="{{ route('projects.progress', $project) }}" class="card space-y-3 rounded-lg p-5">
                        @csrf
                        <h3 class="font-semibold text-gray-800">Atualizar andamento</h3>
                        <textarea name="note" rows="2" required maxlength="5000" class="form-control" placeholder="O que avançou, o que está travando…"></textarea>
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex gap-3 text-sm">
                                @foreach (Project::HEALTH as $key => [$label, $color])
                                    <label class="inline-flex items-center gap-1.5"><input type="radio" name="health" value="{{ $key }}" @checked($project->health === $key) class="border-gray-300"> <span class="h-2.5 w-2.5 rounded-full {{ $color }}"></span>{{ $label }}</label>
                                @endforeach
                            </div>
                            <button class="btn-primary">Registrar</button>
                        </div>
                    </form>
                @endif
            </div>

            <aside class="card rounded-lg p-5">
                <h3 class="mb-3 font-semibold text-gray-800">Histórico</h3>
                <ol class="space-y-3 text-sm">
                    @forelse ($project->updates as $u)
                        <li>
                            <div class="flex items-center gap-1.5 text-xs text-gray-500">
                                @if ($u->health)<span class="h-2 w-2 rounded-full {{ Project::HEALTH[$u->health][1] ?? 'bg-gray-300' }}"></span>@endif
                                {{ $u->user?->name }} · {{ $u->created_at->format('d/m/Y H:i') }}
                            </div>
                            <div class="whitespace-pre-line text-gray-800">{{ $u->note }}</div>
                        </li>
                    @empty
                        <li class="text-gray-500">Nenhuma atualização ainda.</li>
                    @endforelse
                </ol>
            </aside>
        </div>
    </div>
</x-app-layout>
