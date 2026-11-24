@php
    $editing = $deadline->exists;
    $canDelete = $editing && Auth::user()->hasPermission(\App\Enums\Permission::Deadlines);
@endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? $deadline->name : 'Novo vencimento' }}</x-slot>
    <x-slot name="header">
        <a href="{{ route('deadlines.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Vencimentos da empresa</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? 'Editar vencimento' : 'Novo vencimento' }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-2xl mx-auto space-y-4 px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('deadlines.update', $deadline) : route('deadlines.store') }}" enctype="multipart/form-data" class="card space-y-5 rounded-lg p-6">
                @csrf
                @if ($editing) @method('PUT') @endif

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="name" class="form-label">Nome *</label>
                        <input id="name" name="name" required maxlength="255" value="{{ old('name', $deadline->name) }}" placeholder="Ex.: Alvará de funcionamento — matriz" class="form-control">
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>

                    <div>
                        <label for="kind" class="form-label">Tipo *</label>
                        <select id="kind" name="kind" class="form-control">
                            @foreach (\App\Models\CompanyDeadline::KINDS as $key => $label)
                                <option value="{{ $key }}" @selected(old('kind', $deadline->kind) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="issuer" class="form-label">Órgão / empresa</label>
                        <input id="issuer" name="issuer" maxlength="255" value="{{ old('issuer', $deadline->issuer) }}" placeholder="Prefeitura, seguradora, locador…" class="form-control">
                    </div>

                    <div>
                        <label for="expires_at" class="form-label">Validade (vence em) *</label>
                        <input id="expires_at" name="expires_at" type="date" required value="{{ old('expires_at', $deadline->expires_at?->format('Y-m-d')) }}" class="form-control">
                        <x-input-error :messages="$errors->get('expires_at')" class="mt-1" />
                    </div>

                    <div>
                        <label for="notice_days" class="form-label">Avisar quantos dias antes *</label>
                        <input id="notice_days" name="notice_days" type="number" min="1" max="365" required value="{{ old('notice_days', $deadline->notice_days) }}" class="form-control">
                        <p class="mt-1 text-xs text-gray-500">Alvará e AVCB costumam pedir 60 a 90 dias para renovar.</p>
                        <x-input-error :messages="$errors->get('notice_days')" class="mt-1" />
                    </div>

                    <div>
                        <label for="renew_months" class="form-label">Renova a cada (meses)</label>
                        <input id="renew_months" name="renew_months" type="number" min="1" max="120" value="{{ old('renew_months', $deadline->renew_months) }}" placeholder="12" class="form-control">
                        <p class="mt-1 text-xs text-gray-500">Sugere a próxima validade ao clicar em "Renovado".</p>
                    </div>

                    <div>
                        <label for="responsible_id" class="form-label">Responsável</label>
                        <select id="responsible_id" name="responsible_id" class="form-control">
                            <option value="">Ninguém</option>
                            @foreach ($users as $u)
                                <option value="{{ $u->id }}" @selected((string) old('responsible_id', $deadline->responsible_id) === (string) $u->id)>{{ $u->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500">Recebe os avisos e pode renovar, mesmo sem acesso aos outros vencimentos.</p>
                    </div>

                    <div>
                        <label for="sector_id" class="form-label">Setor</label>
                        <select id="sector_id" name="sector_id" class="form-control">
                            <option value="">Empresa toda</option>
                            @foreach ($sectors as $sector)
                                <option value="{{ $sector->id }}" @selected((string) old('sector_id', $deadline->sector_id) === (string) $sector->id)>{{ $sector->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="cost" class="form-label">Valor (R$)</label>
                        <input id="cost" name="cost" type="number" step="0.01" min="0" value="{{ old('cost', $deadline->cost) }}" class="form-control">
                        <x-input-error :messages="$errors->get('cost')" class="mt-1" />
                    </div>

                    <div>
                        <label for="cost_period" class="form-label">Cobrança</label>
                        <select id="cost_period" name="cost_period" class="form-control">
                            @foreach (\App\Models\CompanyDeadline::PERIODS as $key => $label)
                                <option value="{{ $key }}" @selected(old('cost_period', $deadline->cost_period) === $key)>{{ ucfirst($label) }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="document" class="form-label">Documento (PDF, imagem ou Word, até 10 MB)</label>
                        @if ($deadline->document_path)
                            <p class="mb-1 text-sm">Atual: <a href="{{ route('deadlines.document', $deadline) }}" class="link">📎 {{ $deadline->document_name }}</a> <span class="text-xs text-gray-500">(enviar outro substitui)</span></p>
                        @endif
                        <input id="document" name="document" type="file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="block w-full text-sm">
                        <x-input-error :messages="$errors->get('document')" class="mt-1" />
                    </div>

                    <div class="sm:col-span-2">
                        <label for="notes" class="form-label">Observações</label>
                        <textarea id="notes" name="notes" rows="3" maxlength="5000" class="form-control" placeholder="Nº do processo, contato, o que precisa para renovar…">{{ old('notes', $deadline->notes) }}</textarea>
                    </div>

                    @if ($editing)
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700 sm:col-span-2">
                            <input type="checkbox" name="active" value="1" @checked(old('active', $deadline->active)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            Ativo (desmarque se não vai mais renovar: para de avisar)
                        </label>
                    @endif
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
                    <a href="{{ route('deadlines.index') }}" class="btn-secondary">Cancelar</a>
                    <button class="btn-primary">Salvar</button>
                </div>
            </form>

            @if ($editing)
                <div class="flex items-center justify-between text-xs text-gray-500">
                    <span>
                        Cadastrado por {{ $deadline->creator?->name ?? '—' }} em {{ $deadline->created_at->format('d/m/Y') }}
                        @if ($deadline->renewed_at) · última renovação em {{ $deadline->renewed_at->format('d/m/Y') }} @endif
                    </span>
                    @if ($canDelete)
                        <form method="POST" action="{{ route('deadlines.destroy', $deadline) }}" onsubmit="return confirm('Excluir este vencimento?')">
                            @csrf @method('DELETE')
                            <button class="text-red-600 hover:text-red-800">Excluir</button>
                        </form>
                    @endif
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
