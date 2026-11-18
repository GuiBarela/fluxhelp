<x-app-layout>
    <x-slot name="title">Cofre · verificação</x-slot>

    <div class="py-12">
        <div class="mx-auto max-w-sm px-4">
            <form method="POST" action="{{ route('vault.two-factor.verify') }}" class="card space-y-5 rounded-lg p-6 text-center">
                @csrf
                <div>
                    <div class="text-3xl" aria-hidden="true">🔐</div>
                    <h2 class="mt-2 text-lg font-semibold text-gray-900">Cofre de e-mails</h2>
                    <p class="mt-1 text-sm text-gray-600">Digite o código de 6 dígitos do seu aplicativo autenticador.</p>
                </div>

                <div>
                    <label for="code" class="sr-only">Código</label>
                    <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus
                           placeholder="000000" class="form-control mx-auto w-40 text-center font-mono text-2xl tracking-widest">
                    <x-input-error :messages="$errors->get('code')" class="mt-2" />
                </div>

                <button class="btn-primary w-full">Abrir o cofre</button>

                <p class="text-xs text-gray-500">
                    Perdeu o celular? Peça a um administrador para redefinir sua verificação em duas etapas.
                </p>
            </form>
        </div>
    </div>
</x-app-layout>
