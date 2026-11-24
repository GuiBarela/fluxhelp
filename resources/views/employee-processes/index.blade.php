<x-app-layout>
    <x-slot name="title">Admissões e desligamentos</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Admissões e desligamentos</h2>
                <p class="mt-1 text-sm text-gray-500">O RH avisa quem entra e quem sai; a TI recebe um chamado com a checklist (contas, equipamento, licenças, acessos).</p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('employee-processes.create', ['tipo' => 'admissao']) }}" class="btn-primary">+ Admissão</a>
                <a href="{{ route('employee-processes.create', ['tipo' => 'desligamento']) }}" class="btn-secondary">+ Desligamento</a>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto space-y-8 px-4 sm:px-6 lg:px-8">
            @foreach (['Em andamento' => $open, 'Encerrados (últimos 30)' => $closed] as $title => $processes)
                <section class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">{{ $title }}</h3>
                    @forelse ($processes as $process)
                        @php($done = $process->items->whereNotNull('done_at')->count())
                        <a href="{{ route('employee-processes.show', $process) }}" class="flex flex-wrap items-center justify-between gap-4 border-b border-gray-50 px-5 py-3 last:border-0 hover:bg-gray-50">
                            <div class="min-w-0">
                                <div class="text-sm font-medium text-gray-900">
                                    <span @class(['badge me-1', 'bg-green-100 text-green-800' => $process->isAdmission(), 'bg-red-100 text-red-800' => ! $process->isAdmission()])>{{ $process->typeLabel() }}</span>
                                    {{ $process->person_name }}
                                </div>
                                <div class="mt-0.5 text-xs text-gray-500">
                                    {{ $process->isAdmission() ? 'Começa' : 'Sai' }} em {{ $process->effective_date->format('d/m/Y') }}
                                    @if ($process->status === 'aberto' && $process->effective_date->isPast() && ! $process->effective_date->isToday())
                                        <span class="font-medium text-red-600">(data já passou)</span>
                                    @endif
                                    {{ $process->sector ? '· '.$process->sector->name : '' }}
                                    @if ($process->status !== 'aberto') · {{ $process->statusLabel() }} @endif
                                </div>
                            </div>
                            <div class="flex items-center gap-2 text-sm">
                                <span class="h-2 w-24 rounded-full bg-gray-100"><span class="block h-2 rounded-full bg-indigo-500" style="width: {{ $process->items->count() ? round($done / $process->items->count() * 100) : 0 }}%"></span></span>
                                <span class="tabular-nums text-gray-600">{{ $done }}/{{ $process->items->count() }}</span>
                            </div>
                        </a>
                    @empty
                        <p class="px-5 py-8 text-center text-sm text-gray-500">Nada por aqui.</p>
                    @endforelse
                </section>
            @endforeach
        </div>
    </div>
</x-app-layout>
