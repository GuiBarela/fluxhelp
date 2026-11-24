@php($editing = $change->exists)

<x-app-layout>
    <x-slot name="title">{{ $editing ? "Editar {$change->number}" : 'Nova mudança' }}</x-slot>
    <x-slot name="header">
        <div>
            <a href="{{ $editing ? route('changes.show', $change) : route('changes.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; {{ $editing ? $change->number : 'Mudanças' }}</a>
            <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? "Editar: {$change->title}" : 'Nova mudança' }}</h2>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('changes.update', $change) : route('changes.store') }}" class="space-y-6"
                  x-data="{ risk: @js(old('risk', $change->risk ?? 'baixo')) }">
                @csrf
                @if ($editing) @method('PUT') @endif

                @if ($editing && $change->status === 'aprovada')
                    <p class="rounded-md border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900">Esta mudança já foi aprovada. Se alterar a janela, o risco, a descrição ou o plano de volta, ela volta para aprovação.</p>
                @endif

                <section class="card space-y-4 rounded-lg p-6">
                    <div>
                        <label for="title" class="form-label">Título *</label>
                        <input id="title" name="title" value="{{ old('title', $change->title) }}" required maxlength="150" placeholder="Troca do firewall da matriz" class="form-control">
                        <x-input-error :messages="$errors->get('title')" class="mt-1" />
                    </div>
                    <div>
                        <label for="description" class="form-label">O que será feito *</label>
                        <textarea id="description" name="description" rows="4" required maxlength="10000" class="form-control" placeholder="Passo a passo resumido.">{{ old('description', $change->description) }}</textarea>
                        <x-input-error :messages="$errors->get('description')" class="mt-1" />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="scheduled_start" class="form-label">Início *</label>
                            <input id="scheduled_start" name="scheduled_start" type="datetime-local" required class="form-control"
                                   value="{{ old('scheduled_start', $change->scheduled_start?->format('Y-m-d\TH:i')) }}">
                            <x-input-error :messages="$errors->get('scheduled_start')" class="mt-1" />
                        </div>
                        <div>
                            <label for="scheduled_end" class="form-label">Fim previsto</label>
                            <input id="scheduled_end" name="scheduled_end" type="datetime-local" class="form-control"
                                   value="{{ old('scheduled_end', $change->scheduled_end?->format('Y-m-d\TH:i')) }}">
                            <x-input-error :messages="$errors->get('scheduled_end')" class="mt-1" />
                        </div>
                        <div>
                            <label for="risk" class="form-label">Risco</label>
                            <select id="risk" name="risk" x-model="risk" class="form-control">
                                @foreach (\App\Models\ChangeRequest::RISKS as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="assignee_id" class="form-label">Quem executa</label>
                            <select id="assignee_id" name="assignee_id" class="form-control">
                                <option value="">—</option>
                                @foreach ($staff as $person)
                                    <option value="{{ $person->id }}" @selected((string) old('assignee_id', $change->assignee_id) === (string) $person->id)>{{ $person->name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('assignee_id')" class="mt-1" />
                        </div>
                    </div>
                </section>

                <section class="card space-y-4 rounded-lg p-6">
                    <div>
                        <label for="impact" class="form-label">Impacto para as pessoas</label>
                        <textarea id="impact" name="impact" rows="2" maxlength="5000" class="form-control" placeholder="Ex.: internet e VPN fora do ar por até 30 minutos em todas as unidades.">{{ old('impact', $change->impact) }}</textarea>
                        <p class="mt-1 text-xs text-gray-500">Esse texto vai no aviso de manutenção do topo do painel, se você publicar um.</p>
                    </div>
                    <div>
                        <label for="rollback_plan" class="form-label">Como desfazer se der errado <span x-show="risk === 'alto'">*</span></label>
                        <textarea id="rollback_plan" name="rollback_plan" rows="3" maxlength="5000" class="form-control">{{ old('rollback_plan', $change->rollback_plan) }}</textarea>
                        <x-input-error :messages="$errors->get('rollback_plan')" class="mt-1" />
                    </div>
                    @if ($services->isNotEmpty())
                        <div>
                            <label for="services" class="form-label">Serviços afetados</label>
                            @php($chosen = array_map('intval', (array) old('services', $selectedServices)))
                            <select id="services" name="services[]" multiple size="{{ min(6, max(3, $services->count())) }}" class="form-control">
                                @foreach ($services as $s)
                                    <option value="{{ $s->id }}" @selected(in_array($s->id, $chosen, true))>{{ $s->name }}</option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-gray-500">Segure Ctrl para escolher mais de um. Os serviços entram no aviso de manutenção.</p>
                        </div>
                    @endif
                    <div>
                        <label for="problem_id" class="form-label">Resolve o problema</label>
                        <select id="problem_id" name="problem_id" class="form-control">
                            <option value="">—</option>
                            @foreach ($problems as $p)
                                <option value="{{ $p->id }}" @selected((string) old('problem_id', $change->problem_id) === (string) $p->id)>{{ $p->number }} {{ $p->title }}</option>
                            @endforeach
                        </select>
                    </div>
                </section>

                <div class="flex justify-end gap-2">
                    <a href="{{ $editing ? route('changes.show', $change) : route('changes.index') }}" class="btn-secondary">Cancelar</a>
                    <button type="submit" class="btn-primary">Salvar</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
