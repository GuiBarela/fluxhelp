@php
    use App\Models\PhoneLine;
    $editing = $line->exists;
@endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? $line->formattedNumber() : 'Nova linha' }}</x-slot>
    <x-slot name="header">
        <a href="{{ route('phone-lines.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Linhas telefônicas</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? 'Editar linha' : 'Nova linha' }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('phone-lines.update', $line) : route('phone-lines.store') }}" class="card space-y-5 rounded-lg p-6">
                @csrf
                @if ($editing) @method('PUT') @endif

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="number" class="form-label">Número com DDD *</label>
                        <input id="number" name="number" type="tel" required maxlength="20" value="{{ old('number', $editing ? $line->formattedNumber() : '') }}" placeholder="(19) 99999-0000" class="form-control tabular-nums">
                        <x-input-error :messages="$errors->get('number')" class="mt-1" />
                    </div>
                    <div>
                        <label for="status" class="form-label">Situação *</label>
                        <select id="status" name="status" class="form-control">
                            @foreach (PhoneLine::STATUSES as $key => [$label])<option value="{{ $key }}" @selected(old('status', $line->status) === $key)>{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="carrier" class="form-label">Operadora</label>
                        <input id="carrier" name="carrier" maxlength="40" list="operadoras" value="{{ old('carrier', $line->carrier) }}" class="form-control">
                        <datalist id="operadoras">@foreach ($carriers as $c)<option value="{{ $c }}">@endforeach</datalist>
                    </div>
                    <div>
                        <label for="type" class="form-label">Tipo *</label>
                        <select id="type" name="type" class="form-control">
                            @foreach (PhoneLine::TYPES as $key => $label)<option value="{{ $key }}" @selected(old('type', $line->type) === $key)>{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="plan" class="form-label">Plano</label>
                        <input id="plan" name="plan" maxlength="255" value="{{ old('plan', $line->plan) }}" placeholder="Ex.: Empresa 20 GB" class="form-control">
                    </div>
                    <div>
                        <label for="monthly_cost" class="form-label">Valor mensal (R$)</label>
                        <input id="monthly_cost" name="monthly_cost" type="number" step="0.01" min="0" value="{{ old('monthly_cost', $line->monthly_cost) }}" class="form-control">
                        <x-input-error :messages="$errors->get('monthly_cost')" class="mt-1" />
                    </div>
                    <div class="sm:col-span-2">
                        <label for="iccid" class="form-label">Chip (ICCID)</label>
                        <input id="iccid" name="iccid" inputmode="numeric" maxlength="30" value="{{ old('iccid', $line->iccid) }}" placeholder="número impresso no chip (19 ou 20 dígitos)" class="form-control font-mono">
                        <x-input-error :messages="$errors->get('iccid')" class="mt-1" />
                    </div>
                    <div>
                        <label for="employee_id" class="form-label">Com quem está</label>
                        <select id="employee_id" name="employee_id" class="form-control">
                            <option value="">Ninguém</option>
                            @foreach ($employees as $e)<option value="{{ $e->id }}" @selected((string) old('employee_id', $line->employee_id) === (string) $e->id)>{{ $e->name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="sector_id" class="form-label">Setor</label>
                        <select id="sector_id" name="sector_id" class="form-control">
                            <option value="">—</option>
                            @foreach ($sectors as $s)<option value="{{ $s->id }}" @selected((string) old('sector_id', $line->sector_id) === (string) $s->id)>{{ $s->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="phone_id" class="form-label">Aparelho em que está</label>
                        <select id="phone_id" name="phone_id" class="form-control">
                            <option value="">Nenhum / não sei</option>
                            @foreach ($phones as $p)<option value="{{ $p->id }}" @selected((string) old('phone_id', $line->phone_id) === (string) $p->id)>{{ $p->label() }}</option>@endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500">Lista da tela Celulares (se houver aparelhos cadastrados).</p>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="notes" class="form-label">Observações</label>
                        <textarea id="notes" name="notes" rows="3" maxlength="5000" class="form-control" placeholder="Contrato, vencimento da fatura, número do protocolo de portabilidade…">{{ old('notes', $line->notes) }}</textarea>
                    </div>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
                    <a href="{{ route('phone-lines.index') }}" class="btn-secondary">Cancelar</a>
                    <button class="btn-primary">Salvar</button>
                </div>
            </form>

            @if ($editing)
                <div class="flex items-center justify-between text-xs text-gray-500">
                    <span>Última alteração por {{ $line->editor?->name ?? '—' }} em {{ $line->updated_at->format('d/m/Y H:i') }}</span>
                    <form method="POST" action="{{ route('phone-lines.destroy', $line) }}" onsubmit="return confirm('Excluir esta linha? Se ela só foi cancelada, prefira marcar a situação como Cancelada.')">
                        @csrf @method('DELETE')
                        <button class="text-red-600 hover:text-red-800">Excluir</button>
                    </form>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
