@php
    use App\Support\Totp;
    $user = Auth::user();
    $pending = $user->two_factor_secret !== null && ! $user->hasTwoFactor();
@endphp

<section id="duas-etapas" class="scroll-mt-24">
    <header>
        <h2 class="text-lg font-medium text-gray-900">Verificação em duas etapas</h2>
        <p class="mt-1 text-sm text-gray-600">
            Além da senha, pede um código de 6 dígitos gerado no celular (Google Authenticator,
            Microsoft Authenticator, Authy…).
            @can('cofre') É obrigatória para abrir o cofre de e-mails. @endcan
        </p>
    </header>

    @if ($user->hasTwoFactor())
        <p class="mt-4 inline-flex items-center gap-2 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">
            ✓ Ativada em {{ $user->two_factor_confirmed_at->format('d/m/Y') }}
        </p>

        <form method="POST" action="{{ route('two-factor.disable') }}" class="mt-6 space-y-4">
            @csrf
            @method('DELETE')
            <p class="text-sm text-gray-600">Para desativar, confirme sua senha e um código do aplicativo.</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="tf_current_password" value="Senha atual" />
                    <x-text-input id="tf_current_password" name="current_password" type="password" class="mt-1 block w-full" autocomplete="current-password" />
                    <x-input-error :messages="$errors->twoFactorDisable->get('current_password')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="tf_disable_code" value="Código do aplicativo" />
                    <x-text-input id="tf_disable_code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" class="mt-1 block w-full" />
                    <x-input-error :messages="$errors->twoFactorDisable->get('code')" class="mt-2" />
                </div>
            </div>
            <x-danger-button>Desativar</x-danger-button>
        </form>
    @elseif ($pending)
        <ol class="mt-6 list-decimal space-y-4 ps-5 text-sm text-gray-700">
            <li>
                No aplicativo autenticador, toque em <strong>+</strong> e escolha
                <strong>“Inserir chave de configuração”</strong> (ou “Inserir manualmente”).
            </li>
            <li>
                Use <strong>{{ \App\Support\Brand::name() }}</strong> como nome da conta e digite a chave:
                <div class="mt-2 flex flex-wrap items-center gap-2" x-data="{ copied: false }">
                    <code class="select-all rounded-md bg-gray-100 px-3 py-2 font-mono text-base tracking-wider text-gray-900">{{ Totp::formatSecret($user->two_factor_secret) }}</code>
                    <button type="button" class="btn-secondary py-1 text-xs"
                            @click="navigator.clipboard?.writeText(@js($user->two_factor_secret)); copied = true; setTimeout(() => copied = false, 2000)"
                            x-text="copied ? 'Copiada!' : 'Copiar'">Copiar</button>
                </div>
                <p class="mt-1 text-xs text-gray-500">Tipo: baseada em tempo · 6 dígitos · 30 segundos.</p>
            </li>
            <li>
                Digite o código que aparecer no aplicativo:
                <form method="POST" action="{{ route('two-factor.confirm') }}" class="mt-2 flex flex-wrap items-start gap-2">
                    @csrf
                    <div>
                        <x-text-input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="000000"
                                      class="block w-36 text-center font-mono text-lg tracking-widest" aria-label="Código do aplicativo" autofocus />
                        <x-input-error :messages="$errors->get('confirm_code')" class="mt-2" />
                    </div>
                    <x-primary-button>Ativar</x-primary-button>
                </form>
            </li>
        </ol>

        <form method="POST" action="{{ route('two-factor.cancel') }}" class="mt-4">
            @csrf
            @method('DELETE')
            <button class="text-sm text-gray-500 underline hover:text-gray-700">Cancelar configuração</button>
        </form>
    @else
        <form method="POST" action="{{ route('two-factor.enable') }}" class="mt-6">
            @csrf
            <x-primary-button>Configurar</x-primary-button>
        </form>
    @endif
</section>
