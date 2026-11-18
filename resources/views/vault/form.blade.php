@php $editing = $account->exists; @endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? 'Editar conta' : 'Nova conta' }} · Cofre</x-slot>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">🔒 {{ $editing ? 'Editar conta do cofre' : 'Nova conta no cofre' }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('vault.update', $account) : route('vault.store') }}" class="card space-y-5 rounded-lg p-6" autocomplete="off">
                @csrf
                @if ($editing) @method('PUT') @endif

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="email" class="form-label">E-mail *</label>
                        <input id="email" name="email" type="email" value="{{ old('email', $account->email) }}" required autocomplete="off" class="form-control">
                        <x-input-error :messages="$errors->get('email')" class="mt-1" />
                    </div>

                    {{-- O valor atual NUNCA é colocado no formulário. --}}
                    <div class="sm:col-span-2" x-data="{ show: false, gen() { const c = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%&*?'; const a = new Uint32Array(16); crypto.getRandomValues(a); this.$refs.pwd.value = Array.from(a, n => c[n % c.length]).join(''); this.show = true; } }">
                        <label for="password" class="form-label">{{ $editing ? 'Nova senha (deixe em branco para manter a atual)' : 'Senha *' }}</label>
                        <div class="flex gap-2">
                            <input id="password" x-ref="pwd" name="password" :type="show ? 'text' : 'password'" type="password" @required(! $editing) autocomplete="new-password" class="form-control font-mono">
                            <button type="button" @click="show = ! show" class="btn-secondary px-3" x-text="show ? 'Ocultar' : 'Ver'">Ver</button>
                            <button type="button" @click="gen()" class="btn-secondary whitespace-nowrap px-3">Gerar</button>
                        </div>
                        <x-input-error :messages="$errors->get('password')" class="mt-1" />
                    </div>

                    <div>
                        <label for="employee_id" class="form-label">Funcionário</label>
                        <select id="employee_id" name="employee_id" class="form-control">
                            <option value="">—</option>
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}" @selected((string) old('employee_id', $account->employee_id) === (string) $e->id)>{{ $e->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="provider" class="form-label">Provedor</label>
                        <input id="provider" name="provider" list="providers" value="{{ old('provider', $account->provider) }}" class="form-control">
                        <datalist id="providers"><option value="Microsoft 365"><option value="Google Workspace"><option value="Zimbra"><option value="Locaweb"></datalist>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="notes" class="form-label">Observações</label>
                        <textarea id="notes" name="notes" rows="2" class="form-control" placeholder="MFA no celular corporativo…">{{ old('notes', $account->notes) }}</textarea>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 pt-5">
                    <div>
                        @if ($editing)
                            <button type="submit" form="delete-account" class="text-sm font-medium text-red-600 hover:text-red-800">Excluir do cofre</button>
                        @endif
                    </div>
                    <div class="flex gap-2">
                        <a href="{{ route('vault.index') }}" class="btn-secondary">Cancelar</a>
                        <button type="submit" class="btn-primary">Salvar</button>
                    </div>
                </div>
            </form>

            @if ($editing)
                <form id="delete-account" method="POST" action="{{ route('vault.destroy', $account) }}" onsubmit="return confirm('Excluir {{ $account->email }} do cofre? A senha será perdida.')">
                    @csrf @method('DELETE')
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
