{{-- Botão claro/escuro. A escolha fica salva neste navegador; sem escolha, segue o tema do Windows. --}}
<button type="button"
        x-data="{ dark: document.documentElement.classList.contains('dark') }"
        @click="dark = ! dark; document.documentElement.classList.toggle('dark', dark); try { localStorage.setItem('tema', dark ? 'escuro' : 'claro') } catch (e) {}"
        :title="dark ? 'Mudar para modo claro' : 'Mudar para modo escuro'"
        :aria-label="dark ? 'Mudar para modo claro' : 'Mudar para modo escuro'"
        {{ $attributes->class('inline-flex h-9 w-9 items-center justify-center rounded-full text-gray-500 transition hover:bg-gray-100 hover:text-indigo-600 focus:outline-none focus:ring-2 focus:ring-indigo-500') }}>
    {{-- lua (mostrada no modo claro) --}}
    <svg x-show="! dark" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
    {{-- sol (mostrado no modo escuro) --}}
    <svg x-show="dark" x-cloak class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
</button>
