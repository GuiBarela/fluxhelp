<x-app-layout>
    <x-slot name="title">E-mail</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">E-mail</h2>
            <p class="mt-1 text-sm text-gray-500">Por onde saem os avisos de chamado e qual caixa recebe as respostas dos colaboradores.</p>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <form method="POST" action="{{ route('admin.email-settings.update') }}" class="space-y-6"
                  x-data="{ modo: @js(old('modo', $mode)), respostas: @js((bool) old('respostas_ativo', $inbound['enabled'] ?? false)) }">
                @csrf
                @method('PUT')

                {{-- Envio --}}
                <section class="card rounded-lg p-6 space-y-4">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-800">Envio dos e-mails</h3>
                        <p class="mt-1 text-sm text-gray-500">Os e-mails saem com o nome <b>{{ $senderName }}</b> (troque em Gestão → Marca).</p>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="flex cursor-pointer gap-3 rounded-md border p-4" :class="modo === 'padrao' ? 'border-indigo-500 ring-1 ring-indigo-500' : 'border-gray-300'">
                            <input type="radio" name="modo" value="padrao" x-model="modo" class="mt-1 border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            <span>
                                <span class="block font-medium text-gray-800">Envio padrão</span>
                                <span class="block text-sm text-gray-500">
                                    Não precisa configurar nada.
                                    @if ($serverFrom) Sai de <span class="font-mono">{{ $serverFrom }}</span>. @endif
                                    Respostas vão para a caixa de respostas, se ligada abaixo.
                                </span>
                            </span>
                        </label>
                        <label class="flex cursor-pointer gap-3 rounded-md border p-4" :class="modo === 'smtp' ? 'border-indigo-500 ring-1 ring-indigo-500' : 'border-gray-300'">
                            <input type="radio" name="modo" value="smtp" x-model="modo" class="mt-1 border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            <span>
                                <span class="block font-medium text-gray-800">E-mail da empresa (SMTP)</span>
                                <span class="block text-sm text-gray-500">Sai de um endereço da sua empresa, como chamados@suaempresa.com.br.</span>
                            </span>
                        </label>
                    </div>
                    <x-input-error :messages="$errors->get('modo')" />

                    @unless ($serverSends)
                        <p x-show="modo === 'padrao'" class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                            O envio padrão ainda não foi ligado neste servidor: por enquanto os e-mails não saem. Use o e-mail da empresa ou fale com o suporte.
                        </p>
                    @endunless

                    <div x-show="modo === 'smtp'" x-cloak class="grid gap-4 sm:grid-cols-6">
                        <div class="sm:col-span-4">
                            <label for="smtp_host" class="form-label">Servidor SMTP</label>
                            <input id="smtp_host" name="smtp_host" type="text" value="{{ old('smtp_host', $smtp['host'] ?? '') }}" placeholder="smtp.office365.com" class="form-control">
                            <x-input-error :messages="$errors->get('smtp_host')" class="mt-1" />
                        </div>
                        <div class="sm:col-span-2">
                            <label for="smtp_porta" class="form-label">Porta</label>
                            <input id="smtp_porta" name="smtp_porta" type="number" min="1" max="65535" value="{{ old('smtp_porta', $smtp['port'] ?? 587) }}" class="form-control">
                            <x-input-error :messages="$errors->get('smtp_porta')" class="mt-1" />
                        </div>
                        <div class="sm:col-span-3">
                            <label for="smtp_seguranca" class="form-label">Segurança</label>
                            <select id="smtp_seguranca" name="smtp_seguranca" class="form-control">
                                <option value="tls" @selected(old('smtp_seguranca', $smtp['encryption'] ?? 'tls') === 'tls')>STARTTLS (normalmente porta 587)</option>
                                <option value="ssl" @selected(old('smtp_seguranca', $smtp['encryption'] ?? 'tls') === 'ssl')>SSL (normalmente porta 465)</option>
                            </select>
                        </div>
                        <div class="sm:col-span-3">
                            <label for="smtp_remetente" class="form-label">Endereço do remetente</label>
                            <input id="smtp_remetente" name="smtp_remetente" type="email" value="{{ old('smtp_remetente', $smtp['from_address'] ?? '') }}" placeholder="chamados@suaempresa.com.br" class="form-control">
                            <x-input-error :messages="$errors->get('smtp_remetente')" class="mt-1" />
                        </div>
                        <div class="sm:col-span-3">
                            <label for="smtp_usuario" class="form-label">Usuário</label>
                            <input id="smtp_usuario" name="smtp_usuario" type="text" autocomplete="off" value="{{ old('smtp_usuario', $smtp['username'] ?? '') }}" class="form-control">
                            <x-input-error :messages="$errors->get('smtp_usuario')" class="mt-1" />
                        </div>
                        <div class="sm:col-span-3">
                            <label for="smtp_senha" class="form-label">Senha</label>
                            <input id="smtp_senha" name="smtp_senha" type="password" autocomplete="new-password" class="form-control"
                                   placeholder="{{ filled($smtp['password'] ?? null) ? 'Salva. Deixe em branco para manter' : '' }}">
                            <x-input-error :messages="$errors->get('smtp_senha')" class="mt-1" />
                        </div>
                        <p class="sm:col-span-6 text-xs text-gray-500">
                            Microsoft 365 e Google costumam exigir uma <b>senha de app</b> no lugar da senha normal. A senha fica guardada criptografada.
                        </p>
                    </div>
                </section>

                {{-- Respostas --}}
                <section class="card rounded-lg p-6 space-y-4">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-800">Respostas por e-mail</h3>
                        <p class="mt-1 text-sm text-gray-500">O colaborador responde ao e-mail do chamado e a resposta entra no histórico. O sistema confere esta caixa a cada minuto.</p>
                    </div>

                    <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                        <input type="hidden" name="respostas_ativo" value="0">
                        <input type="checkbox" name="respostas_ativo" value="1" x-model="respostas" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        <b>Registrar nos chamados as respostas por e-mail</b>
                    </label>

                    <div x-show="respostas" x-cloak class="grid gap-4 sm:grid-cols-6">
                        <div class="sm:col-span-6">
                            <label for="respostas_endereco" class="form-label">Endereço que recebe as respostas</label>
                            <input id="respostas_endereco" name="respostas_endereco" type="email" value="{{ old('respostas_endereco', $inbound['address'] ?? '') }}" placeholder="chamados@suaempresa.com.br" class="form-control">
                            <p class="mt-1 text-xs text-gray-500">Use uma caixa só para isso: as mensagens lidas são marcadas como lidas.</p>
                            <x-input-error :messages="$errors->get('respostas_endereco')" class="mt-1" />
                        </div>
                        <div class="sm:col-span-4">
                            <label for="imap_host" class="form-label">Servidor IMAP</label>
                            <input id="imap_host" name="imap_host" type="text" value="{{ old('imap_host', $inbound['host'] ?? '') }}" placeholder="outlook.office365.com" class="form-control">
                            <x-input-error :messages="$errors->get('imap_host')" class="mt-1" />
                        </div>
                        <div class="sm:col-span-2">
                            <label for="imap_porta" class="form-label">Porta</label>
                            <input id="imap_porta" name="imap_porta" type="number" min="1" max="65535" value="{{ old('imap_porta', $inbound['port'] ?? 993) }}" class="form-control">
                            <x-input-error :messages="$errors->get('imap_porta')" class="mt-1" />
                        </div>
                        <div class="sm:col-span-3">
                            <label for="imap_seguranca" class="form-label">Segurança</label>
                            <select id="imap_seguranca" name="imap_seguranca" class="form-control">
                                <option value="ssl" @selected(old('imap_seguranca', $inbound['encryption'] ?? 'ssl') === 'ssl')>SSL (normalmente porta 993)</option>
                                <option value="tls" @selected(old('imap_seguranca', $inbound['encryption'] ?? 'ssl') === 'tls')>STARTTLS (normalmente porta 143)</option>
                            </select>
                        </div>
                        <div class="sm:col-span-3">
                            <label for="imap_pasta" class="form-label">Pasta</label>
                            <input id="imap_pasta" name="imap_pasta" type="text" value="{{ old('imap_pasta', $inbound['folder'] ?? 'INBOX') }}" class="form-control">
                            <x-input-error :messages="$errors->get('imap_pasta')" class="mt-1" />
                        </div>
                        <div class="sm:col-span-3">
                            <label for="imap_usuario" class="form-label">Usuário</label>
                            <input id="imap_usuario" name="imap_usuario" type="text" autocomplete="off" value="{{ old('imap_usuario', $inbound['username'] ?? '') }}" class="form-control">
                            <x-input-error :messages="$errors->get('imap_usuario')" class="mt-1" />
                        </div>
                        <div class="sm:col-span-3">
                            <label for="imap_senha" class="form-label">Senha</label>
                            <input id="imap_senha" name="imap_senha" type="password" autocomplete="new-password" class="form-control"
                                   placeholder="{{ filled($inbound['password'] ?? null) ? 'Salva. Deixe em branco para manter' : '' }}">
                            <x-input-error :messages="$errors->get('imap_senha')" class="mt-1" />
                        </div>
                    </div>
                </section>

                <div class="flex justify-end">
                    <button type="submit" class="btn-primary">Salvar e-mail</button>
                </div>
            </form>

            {{-- Testes (usam o que está salvo) --}}
            <section class="card rounded-lg p-6 space-y-4">
                <div>
                    <h3 class="text-lg font-semibold text-gray-800">Testar</h3>
                    <p class="mt-1 text-sm text-gray-500">Os testes usam o que está salvo. Salve antes de testar.</p>
                </div>

                @foreach (['email_test_error', 'imap_test_error'] as $error)
                    @if (session($error))
                        <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session($error) }}</div>
                    @endif
                @endforeach

                <div class="flex flex-wrap gap-3">
                    <form method="POST" action="{{ route('admin.email-settings.test') }}">
                        @csrf
                        <button type="submit" class="btn-secondary">Enviar e-mail de teste para {{ auth()->user()->email }}</button>
                    </form>
                    @if ($inbound['enabled'] ?? false)
                        <form method="POST" action="{{ route('admin.email-settings.test-mailbox') }}">
                            @csrf
                            <button type="submit" class="btn-secondary">Testar a caixa de respostas</button>
                        </form>
                    @endif
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
