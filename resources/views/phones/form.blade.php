@php
    $editing = $phone->exists;
@endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? $phone->label() : 'Novo celular' }}</x-slot>
    <x-slot name="header">
        <a href="{{ route('phones.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Celulares</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? 'Editar celular' : 'Novo celular' }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('phones.update', $phone) : route('phones.store') }}" class="card space-y-6 rounded-lg p-6" autocomplete="off">
                @csrf
                @if ($editing) @method('PUT') @endif

                <section class="grid gap-5 sm:grid-cols-2">
                    <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500 sm:col-span-2">Aparelho</h3>
                    <div>
                        <label for="brand" class="form-label">Marca *</label>
                        <input id="brand" name="brand" required maxlength="60" list="marcas" value="{{ old('brand', $phone->brand) }}" class="form-control">
                        <datalist id="marcas">@foreach ($brands as $b)<option value="{{ $b }}">@endforeach</datalist>
                        <x-input-error :messages="$errors->get('brand')" class="mt-1" />
                    </div>
                    <div>
                        <label for="model" class="form-label">Modelo *</label>
                        <input id="model" name="model" required maxlength="100" value="{{ old('model', $phone->model) }}" placeholder="Ex.: Galaxy A54 128 GB" class="form-control">
                        <x-input-error :messages="$errors->get('model')" class="mt-1" />
                    </div>
                    <div>
                        <label for="phone_number" class="form-label">Número</label>
                        <input id="phone_number" name="phone_number" type="tel" maxlength="30" value="{{ old('phone_number', $phone->phone_number) }}" placeholder="(19) 99999-0000" class="form-control">
                        <x-input-error :messages="$errors->get('phone_number')" class="mt-1" />
                    </div>
                    <div>
                        <label for="color" class="form-label">Cor</label>
                        <input id="color" name="color" maxlength="40" value="{{ old('color', $phone->color) }}" class="form-control">
                    </div>
                    <div>
                        <label for="imei" class="form-label">IMEI</label>
                        <input id="imei" name="imei" inputmode="numeric" maxlength="20" value="{{ old('imei', $phone->imei) }}" placeholder="15 números" class="form-control font-mono">
                        <x-input-error :messages="$errors->get('imei')" class="mt-1" />
                    </div>
                    <div>
                        <label for="imei2" class="form-label">IMEI 2</label>
                        <input id="imei2" name="imei2" inputmode="numeric" maxlength="20" value="{{ old('imei2', $phone->imei2) }}" placeholder="aparelhos com 2 chips" class="form-control font-mono">
                        <x-input-error :messages="$errors->get('imei2')" class="mt-1" />
                    </div>
                    <p class="-mt-3 text-xs text-gray-500 sm:col-span-2">Para ver o IMEI, disque <b>*#06#</b> no aparelho.</p>
                    <div class="sm:col-span-2">
                        <label for="employee_id" class="form-label">Com quem está</label>
                        <select id="employee_id" name="employee_id" class="form-control">
                            <option value="">Ninguém (guardado)</option>
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}" @selected((string) old('employee_id', $phone->employee_id) === (string) $e->id)>{{ $e->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </section>

                <section class="grid gap-5 border-t border-gray-100 pt-5 sm:grid-cols-2">
                    <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500 sm:col-span-2">Conta do aparelho (Google / Apple)</h3>
                    <div>
                        <label for="email" class="form-label">E-mail</label>
                        <input id="email" name="email" type="email" maxlength="255" value="{{ old('email', $phone->email) }}" class="form-control">
                        <x-input-error :messages="$errors->get('email')" class="mt-1" />
                    </div>
                    <div class="sm:col-span-2">
                        <label for="recovery_email" class="form-label">E-mail de recuperação</label>
                        <input id="recovery_email" name="recovery_email" type="email" maxlength="255" value="{{ old('recovery_email', $phone->recovery_email) }}" class="form-control">
                        <x-input-error :messages="$errors->get('recovery_email')" class="mt-1" />
                    </div>
                </section>

                <div>
                    <label for="notes" class="form-label">Observações</label>
                    <textarea id="notes" name="notes" rows="3" maxlength="5000" class="form-control" placeholder="Operadora, plano, PIN do chip, capa/película, estado do aparelho…">{{ old('notes', $phone->notes) }}</textarea>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
                    <a href="{{ route('phones.index') }}" class="btn-secondary">Cancelar</a>
                    <button class="btn-primary">Salvar</button>
                </div>
            </form>

            @if ($editing)
                <div class="flex items-center justify-between text-xs text-gray-500">
                    <span>Última alteração por {{ $phone->editor?->name ?? '—' }} em {{ $phone->updated_at->format('d/m/Y H:i') }}</span>
                    <form method="POST" action="{{ route('phones.destroy', $phone) }}" onsubmit="return confirm('Excluir este celular?')">
                        @csrf @method('DELETE')
                        <button class="text-red-600 hover:text-red-800">Excluir</button>
                    </form>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
