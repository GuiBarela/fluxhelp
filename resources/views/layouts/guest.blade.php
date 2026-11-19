<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('layouts.partials.head')
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <div class="relative min-h-screen flex flex-col sm:justify-center items-center px-4 pt-10 sm:pt-0 bg-gray-100">
            <div class="h-1 w-full bg-indigo-500 absolute top-0 inset-x-0"></div>

            <x-theme-toggle class="absolute top-4 right-4" />

            <a href="/" class="block">
                <x-application-logo class="h-16 sm:h-20" />
            </a>

            <div class="w-full sm:max-w-md mt-8 px-6 py-6 bg-white shadow-md overflow-hidden rounded-lg border-t-4 border-indigo-500">
                <h1 class="mb-4 text-center text-sm font-semibold uppercase tracking-widest text-gray-500">{{ \App\Support\Brand::name() }}</h1>
                {{ $slot }}
            </div>

            <p class="mt-6 text-xs text-gray-400">
                Acesso restrito a colaboradores{{ \App\Support\Brand::company() ? ' '.\App\Support\Brand::company() : '' }}.
            </p>
            <x-credit class="mt-2 text-xs text-gray-400" />
        </div>
    </body>
</html>
