{{--
    Busca geral (Ctrl+K ou "/"): procura páginas, chamados, pessoas/ramais, artigos, equipamentos e vencimentos.
    Setas ↑ ↓ escolhem, Enter abre; Enter sem escolher abre a página completa da busca.
    Qualquer botão pode abrir com: $dispatch('abrir-busca')
--}}
<div x-data="{
        open: false, q: '', groups: [], active: 0, loading: false, timer: null, seq: 0,
        get flat() { return this.groups.flatMap(g => g.items) },
        show() { this.open = true; this.$nextTick(() => this.$refs.input.focus()) },
        hide() { this.open = false },
        search() {
            clearTimeout(this.timer);
            const term = this.q.trim();
            if (term.length < 2 && ! /^#?\d+$/.test(term)) { this.groups = []; this.loading = false; return }
            this.loading = true;
            this.timer = setTimeout(async () => {
                const mine = ++this.seq;
                try {
                    const r = await fetch({{ Js::from(route('search')) }} + '?q=' + encodeURIComponent(term), { headers: { Accept: 'application/json' } });
                    const data = r.ok ? await r.json() : { groups: [] };
                    if (mine === this.seq) { this.groups = data.groups; this.active = 0 }
                } catch (e) { if (mine === this.seq) this.groups = [] }
                if (mine === this.seq) this.loading = false;
            }, 200);
        },
        move(step) { const n = this.flat.length; if (n) this.active = (this.active + step + n) % n },
        go() {
            const item = this.flat[this.active];
            window.location = item ? item.url : {{ Js::from(route('search')) }} + '?q=' + encodeURIComponent(this.q.trim());
        },
        index(gi, ii) { return this.groups.slice(0, gi).reduce((s, g) => s + g.items.length, 0) + ii },
     }"
     @abrir-busca.window="show()"
     @keydown.window.prevent.ctrl.k="open ? hide() : show()"
     @keydown.window.prevent.meta.k="open ? hide() : show()"
     @keydown.window.slash="if (! open && ! ['INPUT', 'TEXTAREA', 'SELECT'].includes($event.target.tagName) && ! $event.target.isContentEditable) { $event.preventDefault(); show() }"
     @keydown.escape.window="hide()"
     class="no-print">
    <div x-show="open" x-cloak x-transition.opacity class="fixed inset-0 z-[60] bg-gray-900/50" @click="hide()"></div>

    <div x-show="open" x-cloak x-transition role="dialog" aria-modal="true" aria-label="Buscar no painel"
         class="fixed inset-x-4 top-[10vh] z-[61] mx-auto max-w-xl overflow-hidden rounded-xl border border-gray-200 bg-white shadow-2xl">
        <div class="flex items-center gap-3 border-b border-gray-200 px-4">
            <svg class="h-5 w-5 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" /></svg>
            <input x-ref="input" x-model="q" @input="search()" @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)" @keydown.enter.prevent="go()"
                   type="text" autocomplete="off" spellcheck="false" aria-label="Buscar"
                   placeholder="Chamado (#42), pessoa, ramal, equipamento, artigo, página…"
                   class="h-12 w-full border-0 bg-transparent px-0 text-sm text-gray-900 focus:ring-0">
            <kbd class="hidden shrink-0 rounded border border-gray-300 px-1.5 text-[11px] text-gray-500 sm:block">Esc</kbd>
        </div>

        <div class="max-h-[60vh] overflow-y-auto">
            <template x-for="(group, gi) in groups" :key="group.group">
                <div>
                    <div class="bg-gray-50 px-4 py-1.5 text-[11px] font-semibold uppercase tracking-wide text-gray-500" x-text="group.group"></div>
                    <template x-for="(item, ii) in group.items" :key="item.url">
                        <a :href="item.url" @mouseenter="active = index(gi, ii)"
                           :class="active === index(gi, ii) ? 'bg-indigo-50' : ''"
                           class="flex items-center justify-between gap-3 px-4 py-2 text-sm">
                            <span class="min-w-0">
                                <span class="block truncate text-gray-900" x-text="item.title"></span>
                                <span class="block truncate text-xs text-gray-500" x-show="item.subtitle" x-text="item.subtitle"></span>
                            </span>
                            <span class="badge shrink-0 bg-gray-100 text-gray-700" x-show="item.badge" x-text="item.badge"></span>
                        </a>
                    </template>
                </div>
            </template>

            <p x-show="loading && ! groups.length" class="px-4 py-6 text-center text-sm text-gray-500">Buscando…</p>
            <p x-show="! loading && q.trim().length >= 2 && ! groups.length" class="px-4 py-6 text-center text-sm text-gray-500">Nada encontrado.</p>
            <p x-show="q.trim().length < 2 && ! groups.length" class="px-4 py-5 text-sm text-gray-500">
                Digite o que procura: número do chamado, nome, ramal, patrimônio, artigo ou o nome de uma tela.
            </p>
        </div>

        <div class="flex items-center justify-between border-t border-gray-100 px-4 py-2 text-[11px] text-gray-400">
            <span>↑ ↓ escolher · Enter abrir</span>
            <span>Ctrl + K em qualquer tela</span>
        </div>
    </div>
</div>
