@php
    $u = Auth::user();
    $isActive = fn ($pattern) => request()->routeIs(...(array) $pattern);

    $unread = $u->unreadNotifications()->count();

    // Itens do menu (já filtrados pelas permissões) — ver App\Support\NavigationMenu.
    $sections = \App\Support\NavigationMenu::sections($u);

    // Seção da página atual (fica sempre aberta).
    $currentSection = collect($sections)->search(fn ($items) => collect($items)->contains(fn ($i) => $isActive($i[2])));

    // Grupo fechado mostra só um número com o total de pendências (vermelho se algum item é alerta).
    $sectionTotals = collect($sections)->map(fn ($items) => [
        'count' => collect($items)->sum(fn ($i) => $i[4]),
        'alert' => collect($items)->contains(fn ($i) => $i[4] > 0 && $i[5]),
    ]);

    // "+ Novo": o que a pessoa pode abrir.
    $newMenu = array_filter([
        Gate::allows('chamados.abrir') ? ['Chamado de TI', route('tickets.create'), 'inbox'] : null,
        ['Pedido a um setor', route('sector-requests.create'), 'inbox-stack'],
        ['Solicitação de compra', route('purchases.create'), 'cart'],
        ['Reembolso', route('expenses.create'), 'receipt'],
    ]);
@endphp

{{--
    Menu recolhido (só ícones): a classe "menu-mini" fica no <html> (aplicada no <head>, antes de desenhar,
    para não piscar). As classes "lg:[.menu-mini_&]:..." só valem no computador com o menu recolhido.
--}}

{{-- Barra do topo no celular: logo + botão do menu --}}
<div class="sticky top-0 z-30 flex h-14 items-center justify-between border-b border-gray-200 bg-white px-4 lg:hidden">
    <button type="button" @click="menu = true" class="-ms-2 rounded-md p-2 text-gray-500 hover:bg-gray-100 hover:text-gray-700" aria-label="Abrir menu">
        <x-nav-icon name="menu" class="h-6 w-6" />
    </button>
    <a href="{{ route('dashboard') }}"><x-application-logo class="h-7" /></a>
    <div class="flex items-center">
        <button type="button" @click="$dispatch('abrir-busca')" class="rounded-full p-2 text-gray-500 hover:bg-gray-100" aria-label="Buscar">
            <x-nav-icon name="search" />
        </button>
        <a href="{{ route('notifications.index') }}" class="relative rounded-full p-2 text-gray-500 hover:bg-gray-100" aria-label="Notificações{{ $unread ? " ({$unread} novas)" : '' }}">
            <x-nav-icon name="bell" />
            @if ($unread)<span class="absolute end-0.5 top-0.5 rounded-full bg-red-600 px-1 text-[10px] font-semibold leading-4 text-white">{{ $unread > 99 ? '99+' : $unread }}</span>@endif
        </a>
        <x-theme-toggle />
    </div>
</div>

{{-- Fundo escuro atrás do menu no celular --}}
<div x-show="menu" x-cloak x-transition.opacity @click="menu = false" class="fixed inset-0 z-40 bg-gray-900/50 lg:hidden"></div>

{{-- Menu lateral --}}
<aside :style="menu && 'transform: translateX(0)'"
       class="fixed inset-y-0 start-0 z-50 flex w-64 -translate-x-full flex-col border-e border-gray-200 bg-white transition-[transform,width] duration-200 lg:sticky lg:top-0 lg:h-screen lg:translate-x-0 lg:[.menu-mini_&]:w-16"
       x-data="{
           mini: document.documentElement.classList.contains('menu-mini'),
           {{-- Grupos começam fechados; cada um lembra se a pessoa abriu. --}}
           opened: (() => { try { return JSON.parse(localStorage.getItem('menu-grupos-abertos') || '[]') } catch (e) { return [] } })(),
           isOpen(s) { return this.opened.includes(s); },
           toggle(s) {
               this.opened = this.isOpen(s) ? this.opened.filter(x => x !== s) : [...this.opened, s];
               try { localStorage.setItem('menu-grupos-abertos', JSON.stringify(this.opened)) } catch (e) {}
           },
           toggleMini() {
               this.mini = ! this.mini;
               document.documentElement.classList.toggle('menu-mini', this.mini);
               try { localStorage.setItem('menu', this.mini ? 'mini' : 'normal') } catch (e) {}
           },
       }"
       aria-label="Menu principal">

    {{-- Recolher / expandir (só no computador): botãozinho redondo na borda do menu, na altura do logo --}}
    <button type="button" @click="toggleMini()" :title="mini ? 'Expandir menu' : 'Recolher menu'" :aria-label="mini ? 'Expandir menu' : 'Recolher menu'"
            class="absolute -end-3 top-[1.65rem] z-10 hidden h-6 w-6 items-center justify-center rounded-full border border-gray-200 bg-white text-gray-400 shadow-sm transition hover:border-indigo-400 hover:text-indigo-600 lg:flex">
        <x-nav-icon name="collapse" class="h-3.5 w-3.5 transition-transform lg:[.menu-mini_&]:rotate-180" />
    </button>

    {{-- Faixa laranja da marca + logo --}}
    <div class="h-1 shrink-0 bg-indigo-500"></div>
    <div class="flex h-16 shrink-0 items-center justify-between px-5 lg:[.menu-mini_&]:justify-center lg:[.menu-mini_&]:px-0">
        <a href="{{ route('dashboard') }}" class="flex items-center gap-2 lg:[.menu-mini_&]:hidden">
            <x-application-logo class="h-8" />
            <span class="border-s border-gray-200 ps-2 text-[11px] font-semibold uppercase tracking-widest text-gray-500">Painel</span>
        </a>
        <a href="{{ route('dashboard') }}" class="hidden lg:[.menu-mini_&]:block" title="Painel">
            <img src="{{ asset('favicon.png') }}" alt="{{ \App\Support\Brand::name() }}" class="h-8 w-8">
        </a>
        <button type="button" @click="menu = false" class="rounded-md p-1 text-gray-400 hover:text-gray-600 lg:hidden" aria-label="Fechar menu">
            <x-nav-icon name="x" />
        </button>
    </div>

    <div class="shrink-0 space-y-2 px-4 pb-3 lg:[.menu-mini_&]:px-2">
        {{-- "+ Novo": chamado, pedido a setor, compra, reembolso --}}
        <div class="relative" x-data="{ novo: false }" @click.outside="novo = false" @keydown.escape="novo = false">
            <button type="button" @click="novo = ! novo" title="Novo" :aria-expanded="novo"
                    class="btn-primary w-full normal-case tracking-normal text-sm lg:[.menu-mini_&]:px-0">
                <x-nav-icon name="plus" class="h-4 w-4" /> <span class="lg:[.menu-mini_&]:hidden">Novo</span>
            </button>
            <div x-show="novo" x-cloak x-transition.opacity
                 class="absolute inset-x-0 top-full z-20 mt-1 rounded-md border border-gray-200 bg-white p-1 shadow-lg lg:[.menu-mini_&]:start-full lg:[.menu-mini_&]:top-0 lg:[.menu-mini_&]:ms-2 lg:[.menu-mini_&]:mt-0 lg:[.menu-mini_&]:w-52">
                @foreach ($newMenu as [$label, $url, $icon])
                    <a href="{{ $url }}" class="flex items-center gap-2.5 rounded px-3 py-2 text-sm text-gray-700 hover:bg-gray-100">
                        <x-nav-icon :name="$icon" class="h-4 w-4 text-gray-400" /> {{ $label }}
                    </a>
                @endforeach
            </div>
        </div>
        {{-- Busca geral (também abre com Ctrl+K ou "/") --}}
        <button type="button" @click="menu = false; $dispatch('abrir-busca')" title="Buscar (Ctrl+K)"
                class="flex w-full items-center gap-2 rounded-md border border-gray-200 bg-gray-50 px-3 py-1.5 text-sm text-gray-500 hover:border-gray-300 hover:text-gray-700 lg:[.menu-mini_&]:justify-center lg:[.menu-mini_&]:px-0">
            <x-nav-icon name="search" class="h-4 w-4" />
            <span class="flex-1 text-start lg:[.menu-mini_&]:hidden">Buscar…</span>
            <kbd class="hidden rounded border border-gray-300 bg-white px-1 text-[10px] text-gray-400 lg:inline lg:[.menu-mini_&]:hidden">Ctrl K</kbd>
        </button>
    </div>

    <nav class="flex-1 space-y-1 overflow-y-auto overflow-x-hidden px-3 pb-4 lg:[.menu-mini_&]:space-y-2 lg:[.menu-mini_&]:px-2">
        @foreach ($sections as $title => $items)
            @php($js = Js::from($title))
            <div @class(['pb-2' => $title === ''])>
                @if ($title !== '')
                    {{-- Cabeçalho do grupo: fechado, mostra o total de pendências --}}
                    <button type="button" @click="toggle({{ $js }})" @disabled($currentSection === $title)
                            class="flex w-full items-center gap-2 rounded-md px-3 py-1.5 text-[11px] font-semibold uppercase tracking-wider text-gray-400 hover:bg-gray-50 hover:text-gray-600 disabled:hover:bg-transparent lg:[.menu-mini_&]:hidden">
                        <span class="flex-1 text-start">{{ $title }}</span>
                        @if ($currentSection !== $title && $sectionTotals[$title]['count'] > 0)
                            <span x-show="! isOpen({{ $js }})" @class(['rounded-full px-1.5 text-[10px] font-semibold normal-case tracking-normal tabular-nums',
                                'bg-red-600 text-white' => $sectionTotals[$title]['alert'], 'bg-indigo-100 text-indigo-800' => ! $sectionTotals[$title]['alert']])>{{ $sectionTotals[$title]['count'] }}</span>
                        @endif
                        @if ($currentSection !== $title)
                            <x-nav-icon name="chevron" class="h-3.5 w-3.5 transition-transform" x-bind:class="isOpen({{ $js }}) ? '' : '-rotate-90'" />
                        @endif
                    </button>
                    {{-- No menu recolhido, uma linha separa as seções --}}
                    <div class="mx-2 mb-2 hidden border-t border-gray-200 lg:[.menu-mini_&]:block"></div>
                @endif

                {{-- Início e o grupo da página atual ficam sempre abertos; os outros começam fechados. Recolhido (ícones), mostra tudo. --}}
                <ul class="mt-0.5 space-y-px" @if ($title !== '' && $currentSection !== $title) x-show="mini || isOpen({{ $js }})" x-cloak x-transition.opacity @endif>
                    @foreach ($items as [$label, $route, $pattern, $icon, $count, $alert])
                        @php($active = $isActive($pattern))
                        <li>
                            <a href="{{ route($route) }}" title="{{ $label }}{{ $count > 0 ? " ({$count})" : '' }}" @if ($active) aria-current="page" @endif
                               @class([
                                   'group relative flex items-center gap-3 rounded-md px-3 py-1.5 text-sm font-medium transition lg:[.menu-mini_&]:justify-center lg:[.menu-mini_&]:px-0 lg:[.menu-mini_&]:py-2',
                                   'bg-indigo-50 text-indigo-700' => $active,
                                   'text-gray-600 hover:bg-gray-100 hover:text-gray-900' => ! $active,
                               ])>
                                @if ($active)<span class="absolute inset-y-1.5 start-0 w-1 rounded-e bg-indigo-500"></span>@endif
                                <x-nav-icon :name="$icon" @class(['text-indigo-600' => $active, 'text-gray-400 group-hover:text-gray-600' => ! $active]) />
                                <span class="min-w-0 flex-1 truncate lg:[.menu-mini_&]:hidden">{{ $label }}</span>
                                @if ($count > 0)
                                    <span @class(['rounded-full px-1.5 py-0.5 text-[11px] font-semibold tabular-nums leading-none',
                                        'lg:[.menu-mini_&]:absolute lg:[.menu-mini_&]:end-1 lg:[.menu-mini_&]:top-0.5 lg:[.menu-mini_&]:px-1 lg:[.menu-mini_&]:text-[9px]',
                                        'bg-red-600 text-white' => $alert, 'bg-indigo-100 text-indigo-800' => ! $alert])>{{ $count }}</span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </nav>

    {{-- Usuário: perfil, tema e sair --}}
    <div class="relative shrink-0 border-t border-gray-200 p-3 lg:[.menu-mini_&]:px-2" x-data="{ open: false }" @click.outside="open = false">
        <div x-show="open" x-cloak x-transition
             class="mb-2 space-y-0.5 lg:[.menu-mini_&]:absolute lg:[.menu-mini_&]:bottom-2 lg:[.menu-mini_&]:start-full lg:[.menu-mini_&]:mb-0 lg:[.menu-mini_&]:ms-2 lg:[.menu-mini_&]:w-52 lg:[.menu-mini_&]:rounded-md lg:[.menu-mini_&]:border lg:[.menu-mini_&]:border-gray-200 lg:[.menu-mini_&]:bg-white lg:[.menu-mini_&]:p-1 lg:[.menu-mini_&]:shadow-lg">
            <div class="hidden px-3 py-2 lg:[.menu-mini_&]:block">
                <div class="truncate text-sm font-medium text-gray-800">{{ $u->name }}</div>
                <div class="truncate text-xs text-gray-500">{{ $u->role->label() }}</div>
            </div>
            <a href="{{ route('profile.edit') }}" class="flex items-center gap-3 rounded-md px-3 py-2 text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900">
                <x-nav-icon name="user" class="h-4 w-4" /> Meu perfil
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="flex w-full items-center gap-3 rounded-md px-3 py-2 text-sm text-gray-600 hover:bg-gray-100 hover:text-red-700">
                    <x-nav-icon name="logout" class="h-4 w-4" /> Sair
                </button>
            </form>
        </div>
        <div class="flex items-center gap-2 lg:[.menu-mini_&]:flex-col">
            <button type="button" @click="open = ! open" title="{{ $u->name }}" class="flex min-w-0 flex-1 items-center gap-3 rounded-md px-2 py-1.5 text-start hover:bg-gray-100 lg:[.menu-mini_&]:justify-center lg:[.menu-mini_&]:px-0" :aria-expanded="open">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-indigo-500 text-xs font-bold text-black">
                    {{ Str::upper(Str::substr($u->name, 0, 1).Str::substr(Str::afterLast($u->name, ' '), 0, 1)) }}
                </span>
                <span class="min-w-0 lg:[.menu-mini_&]:hidden">
                    <span class="block truncate text-sm font-medium text-gray-800">{{ $u->name }}</span>
                    <span class="block truncate text-xs text-gray-500">{{ $u->role->label() }}{{ $u->department ? ' · '.$u->department : '' }}</span>
                </span>
            </button>
            <x-theme-toggle class="hidden lg:inline-flex" />
        </div>
    </div>
</aside>
