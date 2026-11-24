<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('layouts.partials.head')
    </head>
    <body class="font-sans antialiased">
        {{-- menu: gaveta do menu lateral no celular (no computador ele fica sempre à vista) --}}
        <div class="min-h-screen bg-gray-100 lg:flex" x-data="{ menu: false }" @keydown.escape.window="menu = false">
            @include('layouts.navigation')
            @include('layouts.partials.search-palette')

            <div class="min-w-0 flex-1">
                <x-subscription-banner />

            <!-- Page Heading -->
            @isset($header)
                <header class="bg-white shadow">
                    <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            {{-- Avisos de status (ex.: "E-mail fora do ar") para todo mundo --}}
            @php($statusNotices = \App\Models\StatusNotice::current()->latest()->get())
            @if ($statusNotices->isNotEmpty())
                <div class="max-w-7xl mx-auto space-y-2 px-4 pt-6 sm:px-6 lg:px-8" role="status">
                    @foreach ($statusNotices as $notice)
                        <div class="rounded-md border px-4 py-3 text-sm {{ $notice->bannerClasses() }}">
                            <b>{{ $notice->icon() }} {{ $notice->title }}</b>
                            @if ($notice->message)<span class="block sm:inline sm:ms-1">{{ $notice->message }}</span>@endif
                            @if ($notice->ends_at)<span class="block text-xs opacity-75 sm:inline sm:ms-1">(previsão: até {{ $notice->ends_at->format('d/m H:i') }})</span>@endif
                        </div>
                    @endforeach
                </div>
            @endif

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

            @if (session('warning'))
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
                    <div x-data="{ show: true }" x-show="show" x-transition role="alert"
                         class="flex items-start justify-between rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        <span>⚠ {{ session('warning') }}</span>
                        <button type="button" @click="show = false" class="ms-4 text-amber-700 hover:text-amber-900" aria-label="Fechar">&times;</button>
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
        </div>
    </body>
</html>
