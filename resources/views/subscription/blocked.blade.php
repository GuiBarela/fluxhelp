<x-guest-layout>
    <div class="space-y-4 text-center">
        <h2 class="text-lg font-semibold text-gray-800">Acesso suspenso</h2>
        <p class="text-sm text-gray-600">
            O acesso a este sistema está suspenso por pendência de pagamento. Nenhum dado foi apagado:
            tudo volta a funcionar assim que o pagamento for confirmado.
        </p>

        @if ($paymentUrl)
            <a href="{{ $paymentUrl }}" target="_blank" rel="noopener" class="btn-primary inline-flex">Pagar agora</a>
        @else
            <p class="text-sm text-gray-600">Fale com o administrador do sistema na sua empresa.</p>
        @endif

        @auth
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="text-sm text-gray-500 underline hover:text-gray-700">Sair</button>
            </form>
        @endauth
    </div>
</x-guest-layout>
