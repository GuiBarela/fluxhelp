<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('layouts.partials.head')
    </head>
    <body class="font-sans antialiased">
        <div class="min-h-screen bg-gray-100">
            {{-- Faixa com a cor da marca --}}
            <div class="h-1 bg-indigo-500"></div>

            @include('layouts.navigation')

            <x-subscription-banner />

            <!-- Page Heading -->
            @isset($header)
                <header class="bg-white shadow">
                    <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            {{-- Mensagens de sucesso (os códigos internos do Breeze ficam de fora) --}}
            @if (session('status') && ! in_array(session('status'), ['profile-updated', 'password-updated', 'verification-link-sent']))
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
                    <div x-data="{ show: true }" x-show="show" x-transition
                         class="flex items-start justify-between rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
                        <span>{{ session('status') }}</span>
                        <button type="button" @click="show = false" class="ms-4 text-green-700 hover:text-green-900" aria-label="Fechar">&times;</button>
                    </div>
                </div>
            @endif

            @if (session('error'))
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
                    <div x-data="{ show: true }" x-show="show" x-transition role="alert"
                         class="flex items-start justify-between rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                        <span>{{ session('error') }}</span>
                        <button type="button" @click="show = false" class="ms-4 text-red-700 hover:text-red-900" aria-label="Fechar">&times;</button>
                    </div>
                </div>
            @endif

            <!-- Page Content -->
            <main>
                {{ $slot }}
            </main>

            <footer class="py-8 text-center text-xs text-gray-400">
                {{ collect([\App\Support\Brand::name(), \App\Support\Brand::company()])->filter()->implode(' · ') }}
                <x-credit class="block mt-1" />
            </footer>
        </div>
    </body>
</html>
