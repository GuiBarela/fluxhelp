@php
    use App\Enums\TicketPriority;
    use App\Models\RecurringTicket;
    $editing = $recurring->exists;
@endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? 'Editar recorrência' : 'Nova recorrência' }}</x-slot>
    <x-slot name="header">
        <div>
            <a href="{{ route('recurring-tickets.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Chamados recorrentes</a>
            <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? "Editar: {$recurring->title}" : 'Nova recorrência' }}</h2>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('recurring-tickets.update', $recurring) : route('recurring-tickets.store') }}" class="space-y-6"
                  x-data="{ frequency: @js(old('frequency', $recurring->frequency ?? 'semanal')) }">
                @csrf
                @if ($editing) @method('PUT') @endif

                <section class="card space-y-4 rounded-lg p-6">
                    <h3 class="font-semibold text-gray-800">O chamado</h3>
                    <div class="grid gap-4 sm:grid-cols-6">
                        <div class="sm:col-span-6">
                            <label for="title" class="form-label">Título *</label>
                            <input id="title" name="title" value="{{ old('title', $recurring->title) }}" required maxlength="150" placeholder="Conferir backup dos servidores" class="form-control">
                            <x-input-error :messages="$errors->get('title')" class="mt-1" />
                        </div>
                        <div class="sm:col-span-6">
                            <label for="description" class="form-label">Descrição / checklist *</label>
                            <textarea id="description" name="description" rows="5" required maxlength="10000" class="form-control"
                                      placeholder="1. Verificar se o job da noite terminou&#10;2. Testar a restauração de um arquivo">{{ old('description', $recurring->description) }}</textarea>
                            <x-input-error :messages="$errors->get('description')" class="mt-1" />
                        </div>
                        <div class="sm:col-span-2">
                            <label for="category_id" class="form-label">Categoria</label>
                            <select id="category_id" name="category_id" class="form-control">
                                <option value="">—</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}" @selected((string) old('category_id', $recurring->category_id) === (string) $category->id)>{{ $category->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label for="priority" class="form-label">Prioridade</label>
                            <select id="priority" name="priority" class="form-control">
                                @foreach (TicketPriority::cases() as $p)
                                    <option value="{{ $p->value }}" @selected(old('priority', $recurring->priority?->value ?? 'media') === $p->value)>{{ $p->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label for="assignee_id" class="form-label">Responsável</label>
                            <select id="assignee_id" name="assignee_id" class="form-control">
                                <option value="">Regra da categoria</option>
                                @foreach ($staff as $person)
                                    <option value="{{ $person->id }}" @selected((string) old('assignee_id', $recurring->assignee_id) === (string) $person->id)>{{ $person->name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('assignee_id')" class="mt-1" />
                        </div>
                        <div class="sm:col-span-3">
                            <label for="requester_id" class="form-label">Aberto em nome de *</label>
                            <select id="requester_id" name="requester_id" class="form-control">
                                @foreach ($people as $person)
                                    <option value="{{ $person->id }}" @selected((string) old('requester_id', $recurring->requester_id) === (string) $person->id)>{{ $person->name }}</option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-gray-500">Essa pessoa aparece como solicitante e recebe os avisos do chamado.</p>
                            <x-input-error :messages="$errors->get('requester_id')" class="mt-1" />
                        </div>
                    </div>
                </section>

                <section class="card space-y-4 rounded-lg p-6">
                    <h3 class="font-semibold text-gray-800">Quando abrir</h3>
                    <div class="grid gap-4 sm:grid-cols-6">
                        <div class="sm:col-span-2">
                            <label for="frequency" class="form-label">Repetir</label>
                            <select id="frequency" name="frequency" x-model="frequency" class="form-control">
                                @foreach (RecurringTicket::FREQUENCIES as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-2" x-show="frequency === 'semanal'">
                            <label for="weekday" class="form-label">Dia da semana</label>
                            <select id="weekday" name="weekday" class="form-control" :disabled="frequency !== 'semanal'">
                                @foreach (RecurringTicket::WEEKDAYS as $value => $label)
                                    <option value="{{ $value }}" @selected((string) old('weekday', $recurring->weekday ?? 1) === (string) $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('weekday')" class="mt-1" />
                        </div>
                        <div class="sm:col-span-2" x-show="frequency === 'mensal'">
                            <label for="day_of_month" class="form-label">Dia do mês</label>
                            <input id="day_of_month" name="day_of_month" type="number" min="1" max="31" value="{{ old('day_of_month', $recurring->day_of_month ?? 1) }}"
                                   class="form-control" :disabled="frequency !== 'mensal'">
                            <p class="mt-1 text-xs text-gray-500">31 em mês de 30 dias = último dia.</p>
                            <x-input-error :messages="$errors->get('day_of_month')" class="mt-1" />
                        </div>
                        <div class="sm:col-span-2">
                            <label for="time" class="form-label">Horário</label>
                            <input id="time" name="time" type="time" value="{{ old('time', $recurring->time ?? '08:00') }}" required class="form-control">
                            <x-input-error :messages="$errors->get('time')" class="mt-1" />
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-6">
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                            <input type="hidden" name="business_days_only" value="0">
                            <input type="checkbox" name="business_days_only" value="1" @checked(old('business_days_only', $recurring->business_days_only ?? true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            Só em dias úteis (pula fins de semana e feriados)
                        </label>
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                            <input type="hidden" name="active" value="0">
                            <input type="checkbox" name="active" value="1" @checked(old('active', $recurring->active ?? true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            Ativa
                        </label>
                    </div>
                    @if ($editing && $recurring->active && $recurring->next_run_at)
                        <p class="text-sm text-gray-600">Próximo chamado: <b>{{ $recurring->next_run_at->format('d/m/Y H:i') }}</b></p>
                    @endif
                </section>

                <div class="flex items-center justify-between">
                    <div>
                        @if ($editing)
                            <button type="submit" form="delete-recurring" class="text-sm font-medium text-red-600 hover:text-red-800">Excluir recorrência</button>
                        @endif
                    </div>
                    <div class="flex gap-2">
                        <a href="{{ route('recurring-tickets.index') }}" class="btn-secondary">Cancelar</a>
                        <button type="submit" class="btn-primary">Salvar</button>
                    </div>
                </div>
            </form>

            @if ($editing)
                <form id="delete-recurring" method="POST" action="{{ route('recurring-tickets.destroy', $recurring) }}"
                      onsubmit="return confirm({{ \Illuminate\Support\Js::from('Excluir a recorrência '.$recurring->title.'? Os chamados já abertos continuam.') }})">
                    @csrf @method('DELETE')
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
