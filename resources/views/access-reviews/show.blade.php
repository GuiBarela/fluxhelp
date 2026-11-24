<x-app-layout>
    <x-slot name="title">Revisão de acessos: {{ $review->groupName() }}</x-slot>
    <x-slot name="header">
        <div>
            <a href="{{ route('access-reviews.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Revisão de acessos</a>
            <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $review->groupName() }} — {{ $review->period }}</h2>
            <p class="mt-1 text-sm text-gray-500">
                @if ($review->completed_at)
                    Concluída por {{ $review->completedBy?->name }} em {{ $review->completed_at->format('d/m/Y H:i') }}.
                    @if ($review->ticket) Chamado para a TI: <a href="{{ route('tickets.show', $review->ticket) }}" class="link">{{ $review->ticket->number }}</a>. @endif
                @else
                    Revisor: {{ $review->reviewer?->name ?? 'um administrador' }} · prazo {{ $review->due_at->format('d/m/Y') }}
                @endif
            </p>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('access-reviews.complete', $review) }}" class="space-y-4">
                @csrf
                @if ($canDecide)
                    <p class="rounded-md border border-sky-200 bg-sky-50 px-4 py-2 text-sm text-sky-900">
                        Para cada pessoa: ela ainda precisa de tudo o que está listado? Se não (saiu do setor, mudou de função, não usa mais), marque <b>Remover</b> e diga o quê.
                    </p>
                @endif
                <x-input-error :messages="collect($errors->get('decision.*'))->flatten()->unique()->all()" />

                <div class="card overflow-hidden rounded-lg">
                    @foreach ($review->items as $item)
                        <div class="grid gap-3 border-b border-gray-100 px-5 py-4 last:border-0 md:grid-cols-12" x-data="{ d: @js(old("decision.{$item->id}", $item->decision)) }">
                            <div class="md:col-span-5">
                                <div class="font-medium text-gray-900">{{ $item->user->name }}</div>
                                <div class="text-xs text-gray-500">{{ $item->user->email }}{{ $item->user->active ? '' : ' · conta já desativada' }}</div>
                                <div class="mt-1 flex flex-wrap gap-1">
                                    @foreach ($item->permissions as $permission)
                                        <span @class(['badge', 'bg-amber-100 text-amber-800' => str_contains($permission, 'Celulares'), 'bg-gray-100 text-gray-700' => ! str_contains($permission, 'Celulares')])>{{ $permission }}</span>
                                    @endforeach
                                </div>
                            </div>
                            <div class="md:col-span-7">
                                @if ($canDecide)
                                    <div class="flex flex-wrap gap-4 text-sm">
                                        <label class="inline-flex items-center gap-2"><input type="radio" name="decision[{{ $item->id }}]" value="manter" x-model="d" class="text-green-600 focus:ring-green-500"> Manter</label>
                                        <label class="inline-flex items-center gap-2"><input type="radio" name="decision[{{ $item->id }}]" value="remover" x-model="d" class="text-red-600 focus:ring-red-500"> Remover</label>
                                    </div>
                                    <input x-show="d === 'remover'" x-cloak name="comment[{{ $item->id }}]" value="{{ old("comment.{$item->id}") }}" maxlength="255"
                                           placeholder="O que remover e por quê" aria-label="Motivo da remoção de {{ $item->user->name }}" class="form-control mt-2">
                                    <x-input-error :messages="$errors->get('comment.'.$item->id)" class="mt-1" />
                                @else
                                    <span @class(['badge', 'bg-green-100 text-green-800' => $item->decision === 'manter', 'bg-red-100 text-red-800' => $item->decision === 'remover', 'bg-gray-100 text-gray-600' => ! $item->decision])>
                                        {{ ['manter' => 'Mantido', 'remover' => 'Remover'][$item->decision] ?? 'Pendente' }}
                                    </span>
                                    @if ($item->comment)<span class="ms-2 text-sm italic text-gray-700">“{{ $item->comment }}”</span>@endif
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($canDecide)
                    <div class="card space-y-3 rounded-lg p-5">
                        <label for="notes" class="form-label">Observações (opcional)</label>
                        <textarea id="notes" name="notes" rows="2" maxlength="5000" class="form-control">{{ old('notes') }}</textarea>
                        <div class="flex justify-end"><button class="btn-primary">Concluir revisão</button></div>
                    </div>
                @elseif ($review->notes)
                    <p class="text-sm text-gray-700"><b>Observações:</b> {{ $review->notes }}</p>
                @endif
            </form>
        </div>
    </div>
</x-app-layout>
