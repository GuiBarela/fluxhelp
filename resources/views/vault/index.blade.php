<x-app-layout>
    <x-slot name="title">Cofre de e-mails</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">🔒 Cofre de e-mails</h2>
                <p class="mt-1 text-sm text-gray-500">Acesso restrito ao TI. Cada senha exibida fica registrada no histórico de acessos.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('vault.logs') }}" class="btn-secondary">Histórico de acessos</a>
                <a href="{{ route('vault.import') }}" class="btn-secondary">⇪ Importar planilha</a>
                <a href="{{ route('vault.create') }}" class="btn-primary">+ Nova conta</a>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <form method="GET" class="card flex flex-wrap items-end gap-3 rounded-lg p-4">
                <div class="min-w-[14rem] grow">
                    <label for="q" class="form-label">Buscar</label>
                    <input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="E-mail ou funcionário" class="form-control">
                </div>
                <div>
                    <label for="provedor" class="form-label">Provedor</label>
                    <select id="provedor" name="provedor" class="form-control" onchange="this.form.submit()">
                        <option value="">Todos</option>
                        @foreach ($providers as $nome => $total)
                            <option value="{{ $nome }}" @selected(request('provedor') === $nome)>{{ $nome === '(sem)' ? 'Sem provedor' : $nome }} ({{ $total }})</option>
                        @endforeach
                    </select>
                </div>
                @if (request()->hasAny(['q', 'provedor']))
                    <a href="{{ route('vault.index') }}" class="btn-secondary">Limpar</a>
                @endif
                <button class="btn-primary">Filtrar</button>
            </form>

            <div class="card overflow-hidden rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3">E-mail</th>
                                <th class="px-4 py-3">Funcionário</th>
                                <th class="px-4 py-3">Senha</th>
                                <th class="px-4 py-3">Alterada em</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($accounts as $a)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-gray-900">{{ $a->email }}</div>
                                        @if ($a->provider)<div class="text-xs text-gray-500">{{ $a->provider }}</div>@endif
                                    </td>
                                    <td class="px-4 py-3 text-gray-700">{{ $a->employee?->name ?? '—' }}</td>
                                    <td class="px-4 py-3">
                                        {{-- A senha só chega ao navegador ao clicar em "Mostrar" (e isso é auditado). --}}
                                        <div class="flex items-center gap-2"
                                             x-data="{
                                                pwd: null, loading: false, copied: false, timer: null,
                                                async reveal() {
                                                    this.loading = true;
                                                    const r = await fetch('{{ route('vault.reveal', $a) }}', {
                                                        method: 'POST',
                                                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                                                    });
                                                    this.loading = false;
                                                    if (r.status === 423 || r.status === 401) { window.location = '{{ route('vault.two-factor') }}'; return; }
                                                    if (! r.ok) { alert('Não foi possível obter a senha.'); return; }
                                                    this.pwd = (await r.json()).password;
                                                    clearTimeout(this.timer);
                                                    this.timer = setTimeout(() => this.hide(), 30000); // esconde sozinho em 30 s
                                                },
                                                hide() { this.pwd = null; this.copied = false; },
                                                async copy() { await navigator.clipboard.writeText(this.pwd); this.copied = true; setTimeout(() => this.copied = false, 2000); },
                                             }">
                                            <code class="rounded bg-gray-100 px-2 py-0.5 font-mono text-gray-800" x-text="pwd ?? '••••••••••'">••••••••••</code>
                                            <template x-if="pwd === null">
                                                <button type="button" @click="reveal()" :disabled="loading" class="text-xs font-medium text-indigo-600 hover:underline" x-text="loading ? '…' : 'Mostrar'">Mostrar</button>
                                            </template>
                                            <template x-if="pwd !== null">
                                                <span class="flex gap-2 text-xs font-medium">
                                                    <button type="button" @click="copy()" class="text-indigo-600 hover:underline" x-text="copied ? 'Copiado!' : 'Copiar'"></button>
                                                    <button type="button" @click="hide()" class="text-gray-500 hover:underline">Ocultar</button>
                                                </span>
                                            </template>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap text-gray-500" title="por {{ $a->editor?->name }}">{{ $a->password_changed_at?->format('d/m/Y') ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right"><a href="{{ route('vault.edit', $a) }}" class="link">Editar</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-12 text-center text-gray-500">Nenhuma conta no cofre.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div>{{ $accounts->links() }}</div>

            <p class="text-xs text-gray-500">
                As senhas são criptografadas no banco de dados. A sessão do cofre pede sua senha novamente após 15 minutos.
            </p>
        </div>
    </div>
</x-app-layout>
