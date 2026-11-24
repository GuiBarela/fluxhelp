{{-- <head> comum a todas as páginas (layout logado e telas de login). --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#0e0e0e" media="(prefers-color-scheme: dark)">
<meta name="theme-color" content="{{ \App\Support\Brand::color() }}" media="(prefers-color-scheme: light)">

<title>{{ isset($title) ? $title.' · ' : '' }}{{ \App\Support\Brand::name() }}</title>

<link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
<link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
<link rel="apple-touch-icon" href="{{ asset('images/icone-192.png') }}">

{{-- Aplica o tema ANTES de desenhar a página (evita "piscar" branco no modo escuro) --}}
<script>
    (function () {
        try {
            var t = localStorage.getItem('tema');
            var dark = t ? t === 'escuro' : window.matchMedia('(prefers-color-scheme: dark)').matches;
            document.documentElement.classList.toggle('dark', dark);
            // Menu lateral recolhido (só ícones), escolhido pela pessoa neste navegador
            document.documentElement.classList.toggle('menu-mini', localStorage.getItem('menu') === 'mini');
        } catch (e) {}
    })();
</script>
<style>[x-cloak]{display:none!important}</style>

<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

@vite(['resources/css/app.css', 'resources/js/app.js'])

{{-- Cor principal da marca (Administração → Marca): substitui os tons "indigo"/"brand" do tema --}}
<style>{!! \App\Support\Brand::cssVariables() !!}</style>
