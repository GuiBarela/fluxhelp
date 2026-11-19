@php
    $u = Auth::user();

    // Cada item só aparece para quem tem a rotina liberada no setor (Admin → Setores).
    // [rótulo, rota, padrão de rota ativa, permissão necessária (null = todos)]
    $main = array_values(array_filter([
        ['Painel', 'dashboard', 'dashboard', null],
        [$u->isStaff() ? 'Chamados' : 'Meus chamados', 'tickets.index', 'tickets.*', null],
        ['Salas', 'rooms.index', 'rooms.*', 'salas.reservar'],
        ['Funcionários', 'employees.index', 'employees.*', 'funcionarios.ver'],
    ], fn ($item) => $item[3] === null || Gate::allows($item[3])));

    // Aprovações do catálogo: aparece para quem tem algo a decidir (com o número de pendências).
    $pendingApprovals = \App\Models\Ticket::awaitingApprovalBy($u)->count();
    if ($pendingApprovals > 0 || $u->isAdmin() || \App\Models\Sector::where('manager_id', $u->id)->exists()) {
        $main[] = ['Aprovações'.($pendingApprovals ? " ({$pendingApprovals})" : ''), 'approvals.index', 'approvals.*', null];
    }

    $menu = [
        'TI' => [
            ['Inventário e ativos', 'inventory', ['assets.*', 'stock.*', 'licenses.*', 'contracts.*', 'infra.*', 'servers.*', 'domains.*'], Gate::any(['inventario', 'infraestrutura'])],
            ['Respostas prontas', 'canned.index', 'canned.*', Gate::allows('chamados.atender')],
            ['Chamados recorrentes', 'recurring-tickets.index', 'recurring-tickets.*', Gate::allows('chamados.atender')],
        ],
        'Gestão' => [
            ['Relatório de atendimento', 'admin.reports.index', 'admin.reports.*', Gate::allows('relatorios')],
            ['Configurações de atendimento', 'admin.service-settings.index', 'admin.service-settings.*', Gate::allows('atendimento.configurar')],
            ['Catálogo de serviços', 'admin.service-items.index', 'admin.service-items.*', Gate::allows('atendimento.configurar')],
            ['Categorias de chamado', 'admin.categories.index', 'admin.categories.*', Gate::allows('chamados.categorias')],
            ['Cadastro de salas', 'admin.rooms.index', 'admin.rooms.*', Gate::allows('salas.cadastrar')],
            ['Usuários do sistema', 'admin.users.index', 'admin.users.*', $u->isAdmin()],
            ['Setores e permissões', 'admin.sectors.index', 'admin.sectors.*', $u->isAdmin()],
            ['Marca', 'admin.branding.index', 'admin.branding.*', $u->isAdmin()],
            ['E-mail', 'admin.email-settings.index', 'admin.email-settings.*', $u->isAdmin()],
        ],
    ];

    // Grupos com submenu: só os itens liberados; grupo vazio some.
    $groups = array_filter(array_map(
        fn ($items) => array_values(array_filter($items, fn ($item) => $item[3])),
        $menu,
    ));

    $isActive = fn ($pattern) => request()->routeIs(...(array) $pattern);
@endphp

<nav x-data="{ open: false }" class="bg-white border-b border-gray-100">
    <!-- Primary Navigation Menu -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex">
                <!-- Logo -->
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('dashboard') }}" class="flex items-center gap-2">
                        <x-application-logo class="h-9" />
                        <span class="hidden xl:inline border-s border-gray-200 ps-3 text-xs font-semibold uppercase tracking-widest text-gray-500">Painel</span>
                    </a>
                </div>

                <!-- Navigation Links -->
                <div class="hidden space-x-6 lg:-my-px lg:ms-8 lg:flex">
                    @foreach ($main as [$label, $route, $pattern])
                        <x-nav-link :href="route($route)" :active="$isActive($pattern)">{{ $label }}</x-nav-link>
                    @endforeach

                    @foreach ($groups as $groupLabel => $items)
                        @php($groupActive = collect($items)->contains(fn ($i) => $isActive($i[2])))
                        <div class="flex items-center">
                            <x-dropdown align="left" width="56">
                                <x-slot name="trigger">
                                    <button type="button" @class([
                                        'inline-flex h-16 items-center gap-1 border-b-2 px-1 text-sm font-medium leading-5 transition',
                                        'border-indigo-400 text-gray-900' => $groupActive,
                                        'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700' => ! $groupActive,
                                    ])>
                                        {{ $groupLabel }}
                                        <svg class="h-4 w-4 fill-current" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                                    </button>
                                </x-slot>
                                <x-slot name="content">
                                    @foreach ($items as [$label, $route, $pattern])
                                        <x-dropdown-link :href="route($route)" :class="$isActive($pattern) ? 'bg-gray-100 font-medium' : ''">{{ $label }}</x-dropdown-link>
                                    @endforeach
                                </x-slot>
                            </x-dropdown>
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- Settings Dropdown -->
            <div class="hidden lg:flex lg:items-center lg:gap-2 lg:ms-6">
                <x-theme-toggle />
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-gray-500 bg-white hover:text-gray-700 focus:outline-none transition ease-in-out duration-150">
                            <div class="text-right">
                                <div>{{ $u->name }}</div>
                                <div class="text-xs text-gray-400">{{ $u->role->label() }}</div>
                            </div>
                            <div class="ms-1">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                            </div>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        @can('chamados.abrir')
                            <x-dropdown-link :href="route('tickets.create')">Abrir chamado</x-dropdown-link>
                        @endcan
                        <x-dropdown-link :href="route('profile.edit')">Meu perfil</x-dropdown-link>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">
                                Sair
                            </x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <!-- Hamburger -->
            <div class="-me-2 flex items-center gap-1 lg:hidden">
                <x-theme-toggle />
                <button @click="open = ! open" class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-none focus:bg-gray-100 focus:text-gray-500 transition duration-150 ease-in-out" aria-label="Menu">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Responsive Navigation Menu -->
    <div :class="{'block': open, 'hidden': ! open}" class="hidden lg:hidden">
        <div class="pt-2 pb-3 space-y-1">
            @foreach ($main as [$label, $route, $pattern])
                <x-responsive-nav-link :href="route($route)" :active="$isActive($pattern)">{{ $label }}</x-responsive-nav-link>
            @endforeach
            @can('chamados.abrir')
                <x-responsive-nav-link :href="route('tickets.create')" :active="request()->routeIs('tickets.create')">Abrir chamado</x-responsive-nav-link>
            @endcan

            @foreach ($groups as $groupLabel => $items)
                <div class="px-4 pt-3 text-xs font-semibold uppercase tracking-wide text-gray-400">{{ $groupLabel }}</div>
                @foreach ($items as [$label, $route, $pattern])
                    <x-responsive-nav-link :href="route($route)" :active="$isActive($pattern)">{{ $label }}</x-responsive-nav-link>
                @endforeach
            @endforeach
        </div>

        <!-- Responsive Settings Options -->
        <div class="pt-4 pb-1 border-t border-gray-200">
            <div class="px-4">
                <div class="font-medium text-base text-gray-800">{{ $u->name }}</div>
                <div class="font-medium text-sm text-gray-500">{{ $u->email }}</div>
            </div>

            <div class="mt-3 space-y-1">
                <x-responsive-nav-link :href="route('profile.edit')">Meu perfil</x-responsive-nav-link>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <x-responsive-nav-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">
                        Sair
                    </x-responsive-nav-link>
                </form>
            </div>
        </div>
    </div>
</nav>
