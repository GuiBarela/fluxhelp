@php($admission = $type === 'admissao')

<x-app-layout>
    <x-slot name="title">{{ $admission ? 'Nova admissão' : 'Novo desligamento' }}</x-slot>
    <x-slot name="header">
        <div>
            <a href="{{ route('employee-processes.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Admissões e desligamentos</a>
            <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $admission ? 'Nova admissão' : 'Novo desligamento' }}</h2>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('employee-processes.store') }}" class="card space-y-4 rounded-lg p-6">
                @csrf
                <input type="hidden" name="type" value="{{ $type }}">

                @if ($admission)
                    <div>
                        <label for="person_name" class="form-label">Nome de quem está chegando *</label>
                        <input id="person_name" name="person_name" value="{{ old('person_name') }}" required maxlength="150" class="form-control">
                        <x-input-error :messages="$errors->get('person_name')" class="mt-1" />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="sector_id" class="form-label">Setor</label>
                            <select id="sector_id" name="sector_id" class="form-control">
                                <option value="">—</option>
                                @foreach ($sectors as $s)
                                    <option value="{{ $s->id }}" @selected((string) old('sector_id') === (string) $s->id)>{{ $s->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="job_title" class="form-label">Cargo</label>
                            <input id="job_title" name="job_title" value="{{ old('job_title') }}" maxlength="100" class="form-control">
                        </div>
                    </div>
                @else
                    <div>
                        <label for="employee_id" class="form-label">Quem está saindo *</label>
                        <select id="employee_id" name="employee_id" required class="form-control">
                            <option value="">Escolha…</option>
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}" @selected((string) old('employee_id', $preselected) === (string) $e->id)>{{ $e->name }}{{ $e->sector ? ' — '.$e->sector->name : '' }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500">A checklist já vem com os equipamentos, licenças, e-mails e o acesso ao painel que estão com a pessoa.</p>
                        <x-input-error :messages="$errors->get('employee_id')" class="mt-1" />
                    </div>
                @endif

                <div>
                    <label for="effective_date" class="form-label">{{ $admission ? 'Primeiro dia *' : 'Último dia *' }}</label>
                    <input id="effective_date" name="effective_date" type="date" max="9999-12-31" value="{{ old('effective_date') }}" required class="form-control sm:w-56">
                    <x-input-error :messages="$errors->get('effective_date')" class="mt-1" />
                </div>

                <div>
                    <label for="notes" class="form-label">Observações para a TI</label>
                    <textarea id="notes" name="notes" rows="3" maxlength="5000" class="form-control"
                              placeholder="{{ $admission ? 'Ex.: precisa de notebook, acesso ao sistema financeiro e à pasta Contratos.' : 'Ex.: repassar os e-mails para o gestor; guardar os arquivos por 90 dias.' }}">{{ old('notes') }}</textarea>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-100 pt-4">
                    <a href="{{ route('employee-processes.index') }}" class="btn-secondary">Cancelar</a>
                    <button type="submit" class="btn-primary">Registrar e avisar a TI</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
