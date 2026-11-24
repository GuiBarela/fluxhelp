@php $editing = $employee->exists; @endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? 'Editar funcionário' : 'Novo funcionário' }}</x-slot>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? 'Editar funcionário' : 'Novo funcionário' }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('employees.update', $employee) : route('employees.store') }}" class="card space-y-5 rounded-lg p-6">
                @csrf
                @if ($editing) @method('PUT') @endif

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="name" class="form-label">Nome completo *</label>
                        <input id="name" name="name" value="{{ old('name', $employee->name) }}" required class="form-control">
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>

                    <div>
                        <label for="sector_id" class="form-label">Setor</label>
                        <select id="sector_id" name="sector_id" class="form-control">
                            <option value="">Sem setor</option>
                            @foreach ($sectors as $sector)
                                <option value="{{ $sector->id }}" @selected((string) old('sector_id', $employee->sector_id) === (string) $sector->id)>{{ $sector->name }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('sector_id')" class="mt-1" />
                    </div>

                    <div>
                        <label for="location" class="form-label">Local</label>
                        <select id="location" name="location" class="form-control">
                            <option value="">—</option>
                            @foreach (\App\Models\Employee::locations() as $loc)
                                <option value="{{ $loc }}" @selected(old('location', $employee->location ?? request('local')) === $loc)>{{ $loc }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('location')" class="mt-1" />
                    </div>

                    <div>
                        <label for="job_title" class="form-label">Cargo</label>
                        <input id="job_title" name="job_title" value="{{ old('job_title', $employee->job_title) }}" class="form-control">
                        <x-input-error :messages="$errors->get('job_title')" class="mt-1" />
                    </div>

                    <div class="sm:col-span-2">
                        <label for="manager_id" class="form-label">Gestor imediato</label>
                        <select id="manager_id" name="manager_id" class="form-control">
                            <option value="">Ninguém (topo do organograma)</option>
                            @foreach ($managers as $m)
                                <option value="{{ $m->id }}" @selected((string) old('manager_id', $employee->manager_id) === (string) $m->id)>{{ $m->name }}{{ $m->job_title ? " — {$m->job_title}" : '' }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500">A quem esta pessoa responde. Monta o organograma.</p>
                        <x-input-error :messages="$errors->get('manager_id')" class="mt-1" />
                    </div>

                    <div class="sm:col-span-2">
                        <label for="email" class="form-label">E-mail corporativo</label>
                        <input id="email" name="email" type="email" value="{{ old('email', $employee->email) }}" class="form-control">
                        <x-input-error :messages="$errors->get('email')" class="mt-1" />
                    </div>

                    <div>
                        <label for="phone" class="form-label">Número corporativo</label>
                        <input id="phone" name="phone" type="tel" value="{{ old('phone', $employee->phone) }}" placeholder="(11) 91234-5678" class="form-control">
                        <x-input-error :messages="$errors->get('phone')" class="mt-1" />
                    </div>

                    <div>
                        <label for="extension" class="form-label">Ramal interno</label>
                        <input id="extension" name="extension" inputmode="numeric" value="{{ old('extension', $employee->extension) }}" placeholder="Ex.: 215" class="form-control">
                        <x-input-error :messages="$errors->get('extension')" class="mt-1" />
                    </div>

                    <div>
                        <label for="user_id" class="form-label">Conta no sistema</label>
                        <select id="user_id" name="user_id" class="form-control">
                            <option value="">Nenhuma</option>
                            @foreach ($users as $u)
                                <option value="{{ $u->id }}" @selected((string) old('user_id', $employee->user_id) === (string) $u->id)>{{ $u->name }} ({{ $u->email }})</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500">Opcional: liga a ficha ao login do funcionário.</p>
                        <x-input-error :messages="$errors->get('user_id')" class="mt-1" />
                    </div>

                    <div class="flex items-center">
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                            <input type="hidden" name="active" value="0">
                            <input type="checkbox" name="active" value="1" @checked(old('active', $employee->active ?? true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            Funcionário ativo
                        </label>
                    </div>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
                    <a href="{{ route('employees.index') }}" class="btn-secondary">Cancelar</a>
                    <button type="submit" class="btn-primary">Salvar</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
