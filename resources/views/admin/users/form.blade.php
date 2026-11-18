@php use App\Enums\Permission; use App\Enums\Role; $editing = $user->exists; @endphp

<x-app-layout>
    <x-slot name="title">{{ $editing ? 'Editar usuário' : 'Novo usuário' }}</x-slot>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $editing ? 'Editar usuário' : 'Novo usuário' }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $editing ? route('admin.users.update', $user) : route('admin.users.store') }}" class="card space-y-5 rounded-lg p-6"
                  x-data="{
                      role: @js(old('role', $user->role?->value ?? 'usuario')),
                      sector: @js((string) old('sector_id', $user->sector_id ?? '')),
                      access: @js(
                          $sectors->mapWithKeys(fn ($s) => [(string) $s->id => array_map(fn ($p) => $p->label(), $s->permissionList())])
                              ->put('', array_map(fn ($p) => $p->label(), Permission::defaults()))
                      ),
                  }">
                @csrf
                @if ($editing) @method('PUT') @endif

                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="name" class="form-label">Nome *</label>
                        <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" required class="form-control">
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>

                    <div>
                        <label for="email" class="form-label">E-mail *</label>
                        <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required class="form-control">
                        <x-input-error :messages="$errors->get('email')" class="mt-1" />
                    </div>

                    <div>
                        <label for="role" class="form-label">Perfil *</label>
                        <select id="role" name="role" x-model="role" class="form-control">
                            @foreach (Role::cases() as $r)
                                <option value="{{ $r->value }}">{{ $r->label() }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('role')" class="mt-1" />
                    </div>

                    <div class="sm:col-span-2">
                        <label for="sector_id" class="form-label">Setor</label>
                        <select id="sector_id" name="sector_id" x-model="sector" class="form-control">
                            <option value="">Sem setor</option>
                            @foreach ($sectors as $sector)
                                <option value="{{ $sector->id }}">{{ $sector->name }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('sector_id')" class="mt-1" />

                        {{-- O que a pessoa vai poder acessar --}}
                        <div class="mt-2 rounded-md bg-gray-50 px-3 py-2 text-xs text-gray-600">
                            <template x-if="role === 'admin'">
                                <p><b>Administrador:</b> acesso a tudo, inclusive usuários e setores.</p>
                            </template>
                            <template x-if="role !== 'admin'">
                                <p>
                                    <b>Vai acessar:</b> <span x-text="(access[sector] ?? access['']).join(' · ') || 'nada (setor sem rotinas liberadas)'"></span>.
                                    <a href="{{ route('admin.sectors.index') }}" class="link font-normal">Alterar em Setores</a>
                                </p>
                            </template>
                        </div>
                    </div>

                    <div class="flex items-center">
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                            <input type="hidden" name="active" value="0">
                            <input type="checkbox" name="active" value="1" @checked(old('active', $user->active ?? true))
                                   class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            Conta ativa (pode fazer login)
                        </label>
                    </div>
                </div>

                <fieldset class="space-y-4 border-t border-gray-100 pt-5">
                    <legend class="text-sm font-semibold text-gray-800">
                        {{ $editing ? 'Redefinir senha (deixe em branco para manter)' : 'Senha inicial' }}
                    </legend>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="password" class="form-label">Senha {{ $editing ? '' : '*' }}</label>
                            <input id="password" name="password" type="password" autocomplete="new-password" @required(! $editing) class="form-control">
                            <x-input-error :messages="$errors->get('password')" class="mt-1" />
                        </div>
                        <div>
                            <label for="password_confirmation" class="form-label">Confirmar senha</label>
                            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" class="form-control">
                        </div>
                    </div>
                </fieldset>

                <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
                    <a href="{{ route('admin.users.index') }}" class="btn-secondary">Cancelar</a>
                    <button type="submit" class="btn-primary">Salvar</button>
                </div>
            </form>

            @if ($editing && $user->two_factor_secret !== null)
                <form method="POST" action="{{ route('admin.users.two-factor.reset', $user) }}" class="card mt-6 flex flex-wrap items-center justify-between gap-3 rounded-lg p-5"
                      onsubmit="return confirm('Redefinir a verificação em duas etapas de {{ e($user->name) }}? A pessoa terá de configurar o aplicativo de novo.')">
                    @csrf
                    @method('DELETE')
                    <div class="text-sm">
                        <div class="font-medium text-gray-900">Verificação em duas etapas {{ $user->hasTwoFactor() ? 'ativada' : '(configuração pendente)' }}</div>
                        <div class="text-gray-500">Use se a pessoa perdeu ou trocou o celular.</div>
                    </div>
                    <button class="btn border border-red-200 text-red-700 hover:bg-red-50">Redefinir</button>
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
