@php
    use Illuminate\Support\Carbon;
@endphp

<x-app-layout>
    <x-slot name="title">Conversas individuais</x-slot>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Conversas individuais</h2>
        <p class="mt-1 text-sm text-gray-500">Registre as conversas 1:1 com cada pessoa da equipe e o que ficou combinado. Só você e a diretoria veem.</p>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            @if ($team->isNotEmpty())
                <div class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Minha equipe</h3>
                    <ul class="divide-y divide-gray-100">
                        @foreach ($team as $e)
                            @php
                                $l = $last->get($e->id);
                                $lastOn = $l?->last_on ? Carbon::parse($l->last_on) : null;
                                $nextOn = $l?->next_on ? Carbon::parse($l->next_on) : null;
                                $pending = $open->get($e->id, collect());
                                $late = ! $lastOn || $lastOn->lt(today()->subDays(60));
                            @endphp
                            <li>
                                <a href="{{ route('one-on-ones.person', $e) }}" class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50">
                                    <div>
                                        <div class="font-medium text-gray-900">{{ $e->name }}</div>
                                        <div class="text-xs text-gray-500">{{ collect([$e->job_title, $e->sector?->name])->filter()->join(' · ') }}</div>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2 text-xs">
                                        @if ($pending->isNotEmpty())<span class="badge bg-indigo-100 text-indigo-800">{{ $pending->count() }} combinado(s) em aberto</span>@endif
                                        @if ($nextOn && $nextOn->gte(today()))<span class="badge bg-gray-100 text-gray-700">próxima {{ $nextOn->format('d/m') }}</span>@endif
                                        <span @class(['badge', 'bg-amber-100 text-amber-800' => $late, 'bg-green-100 text-green-800' => ! $late])>
                                            {{ $lastOn ? 'última '.$lastOn->format('d/m/Y') : 'nenhuma conversa ainda' }}
                                        </span>
                                    </div>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <p class="text-xs text-gray-500">Em amarelo: sem conversa há mais de 60 dias. Sugestão: uma conversa curta por mês com cada pessoa.</p>
            @endif

            @if ($seesAll && $recent->isNotEmpty())
                <div class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Conversas recentes na empresa</h3>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach ($recent as $c)
                            <li class="flex justify-between gap-3 px-5 py-2">
                                <a href="{{ route('one-on-ones.person', $c->employee_id) }}" class="hover:text-indigo-700">{{ $c->manager?->name }} com <b>{{ $c->employee?->name }}</b></a>
                                <span class="text-gray-500">{{ $c->held_on->format('d/m/Y') }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
