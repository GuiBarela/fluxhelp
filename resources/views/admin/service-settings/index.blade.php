@php
    $weekdays = [1 => 'Seg', 2 => 'Ter', 3 => 'Qua', 4 => 'Qui', 5 => 'Sex', 6 => 'Sáb', 7 => 'Dom'];
    $days = old('dias', $settings['expediente.dias']);
@endphp

<x-app-layout>
    <x-slot name="title">Configurações de atendimento</x-slot>
    <x-slot name="header">
        <div>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Configurações de atendimento</h2>
            <p class="mt-1 text-sm text-gray-500">Horário em que o prazo dos chamados corre, feriados e automações.</p>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <form method="POST" action="{{ route('admin.service-settings.update') }}" class="space-y-6">
                @csrf
                @method('PUT')

                {{-- Expediente --}}
                <section class="card rounded-lg p-6" x-data="{ ativo: @js((bool) old('expediente_ativo', $settings['expediente.ativo'])) }">
                    <h3 class="text-lg font-semibold text-gray-800">⏱ Prazo (SLA) em horário comercial</h3>
                    <p class="mt-1 text-sm text-gray-500">
                        O prazo de cada prioridade (Urgente 4h, Alta 8h, Média 24h, Baixa 72h) conta só dentro do expediente.
                        Um chamado urgente aberto na sexta às 17h vence na segunda às 11h, e não na sexta à noite.
                        Enquanto o chamado está <b>Aguardando usuário</b>, o prazo fica pausado.
                    </p>

                    <label class="mt-4 inline-flex items-center gap-2 text-sm text-gray-700">
                        <input type="hidden" name="expediente_ativo" value="0">
                        <input type="checkbox" name="expediente_ativo" value="1" x-model="ativo" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        <b>Contar o prazo só no expediente</b> <span class="text-gray-500">(desmarcado = 24 horas por dia, todos os dias)</span>
                    </label>

                    <div class="mt-4 grid gap-4 sm:grid-cols-3" :class="! ativo && 'opacity-50'">
                        <fieldset class="sm:col-span-3">
                            <legend class="form-label">Dias de expediente</legend>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($weekdays as $n => $label)
                                    <label class="cursor-pointer">
                                        <input type="checkbox" name="dias[]" value="{{ $n }}" @checked(in_array($n, array_map('intval', (array) $days), true)) class="peer sr-only">
                                        <span class="inline-block rounded-md border border-gray-300 px-3 py-1.5 text-sm text-gray-600 peer-checked:border-indigo-500 peer-checked:bg-indigo-50 peer-checked:font-semibold peer-checked:text-indigo-700">{{ $label }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <x-input-error :messages="$errors->get('dias')" class="mt-1" />
                        </fieldset>
                        <div>
                            <label for="inicio" class="form-label">Início</label>
                            <input id="inicio" name="inicio" type="time" value="{{ old('inicio', $settings['expediente.inicio']) }}" required class="form-control">
                        </div>
                        <div>
                            <label for="fim" class="form-label">Fim</label>
                            <input id="fim" name="fim" type="time" value="{{ old('fim', $settings['expediente.fim']) }}" required class="form-control">
                            <x-input-error :messages="$errors->get('fim')" class="mt-1" />
                        </div>
                    </div>
                </section>

                {{-- Automações --}}
                <section class="card rounded-lg p-6">
                    <h3 class="text-lg font-semibold text-gray-800">⚙️ Automações</h3>
                    <p class="mt-1 text-sm text-gray-500">Rodam sozinhas pelo agendador. A atribuição automática é configurada em cada <a href="{{ route('admin.categories.index') }}" class="link">categoria</a>.</p>

                    <div class="mt-4 grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="aviso_minutos" class="form-label">Avisar o técnico antes do prazo vencer</label>
                            <div class="flex items-center gap-2">
                                <input id="aviso_minutos" name="aviso_minutos" type="number" min="0" max="1440" value="{{ old('aviso_minutos', $settings['automacao.aviso_minutos']) }}" class="form-control w-28">
                                <span class="text-sm text-gray-500">minutos antes (0 = não avisar)</span>
                            </div>
                            <x-input-error :messages="$errors->get('aviso_minutos')" class="mt-1" />
                        </div>
                        <div>
                            <label for="fechar_apos_dias" class="form-label">Fechar resolvidos sem resposta do usuário</label>
                            <div class="flex items-center gap-2">
                                <input id="fechar_apos_dias" name="fechar_apos_dias" type="number" min="0" max="60" value="{{ old('fechar_apos_dias', $settings['automacao.fechar_apos_dias']) }}" class="form-control w-28">
                                <span class="text-sm text-gray-500">dias depois de resolvido (0 = nunca)</span>
                            </div>
                            <x-input-error :messages="$errors->get('fechar_apos_dias')" class="mt-1" />
                        </div>
                        <label class="inline-flex items-start gap-2 text-sm text-gray-700 sm:col-span-2">
                            <input type="hidden" name="escalar_atraso" value="0">
                            <input type="checkbox" name="escalar_atraso" value="1" @checked(old('escalar_atraso', $settings['automacao.escalar_atraso'])) class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            <span><b>Escalonar atrasos</b>: quando o prazo vence, avisar também os administradores.</span>
                        </label>
                    </div>
                </section>

                {{-- Chamados por e-mail --}}
                <section class="card space-y-4 rounded-lg p-6">
                    <div>
                        <h3 class="font-semibold text-gray-800">Chamados por e-mail</h3>
                        <p class="mt-1 text-sm text-gray-500">
                            @if ($inboundAddress)
                                E-mails enviados para <b>{{ $inboundAddress }}</b> que não forem resposta a um chamado viram um chamado novo,
                                aberto em nome de quem mandou. Só vale para quem tem conta ativa no painel; e-mails de fora são ignorados.
                            @else
                                A leitura da caixa de chamados está desligada no servidor (HELPDESK_INBOUND_ENABLED). Esta opção só vale quando ela estiver ligada.
                            @endif
                        </p>
                    </div>
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="hidden" name="inbound_criar_chamados" value="0">
                        <input type="checkbox" name="inbound_criar_chamados" value="1" @checked(old('inbound_criar_chamados', $settings['inbound.criar_chamados'])) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        Abrir chamado com e-mails novos (e com respostas a chamados já encerrados)
                    </label>
                    <div class="sm:w-1/2">
                        <label for="inbound_categoria" class="form-label">Categoria dos chamados abertos por e-mail</label>
                        <select id="inbound_categoria" name="inbound_categoria" class="form-control">
                            <option value="">Sem categoria (a TI classifica)</option>
                            @foreach ($categories as $c)
                                <option value="{{ $c->id }}" @selected((string) old('inbound_categoria', $settings['inbound.categoria']) === (string) $c->id)>{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </section>

                {{-- Avisos no Microsoft Teams --}}
                <section class="card space-y-4 rounded-lg p-6">
                    <div>
                        <h3 class="font-semibold text-gray-800">Avisos no Microsoft Teams</h3>
                        <p class="mt-1 text-sm text-gray-500">
                            Mensagem num canal do Teams para o que pede ação rápida. No Teams: no canal, <b>⋯ → Fluxos de trabalho →
                            “Postar em um canal quando uma solicitação de webhook for recebida”</b>, e cole aqui o endereço gerado.
                        </p>
                    </div>
                    <div>
                        <label for="teams_webhook" class="form-label">Endereço do webhook</label>
                        <input id="teams_webhook" name="teams_webhook" type="url" value="{{ old('teams_webhook', $settings['teams.webhook']) }}" maxlength="2000"
                               placeholder="https://…" class="form-control font-mono text-xs">
                        <p class="mt-1 text-xs text-gray-500">Vazio = sem avisos no Teams.</p>
                        <x-input-error :messages="$errors->get('teams_webhook')" class="mt-1" />
                    </div>
                    <fieldset class="space-y-2">
                        <legend class="form-label">Avisar quando houver</legend>
                        @foreach (\App\Services\TeamsNotifier::EVENTS as $key => $label)
                            @php($field = str_replace('.', '_', $key))
                            <label class="flex items-center gap-2 text-sm text-gray-700">
                                <input type="hidden" name="{{ $field }}" value="0">
                                <input type="checkbox" name="{{ $field }}" value="1" @checked(old($field, $settings[$key])) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                {{ $label }}
                            </label>
                        @endforeach
                    </fieldset>
                    @if ($settings['teams.webhook'])
                        <button type="submit" form="teams-test" class="btn-secondary">Enviar mensagem de teste</button>
                    @endif
                </section>

                <div class="flex justify-end">
                    <button type="submit" class="btn-primary">Salvar configurações</button>
                </div>
            </form>

            <form id="teams-test" method="POST" action="{{ route('admin.service-settings.teams-test') }}">@csrf</form>

            {{-- Feriados --}}
            <section class="card rounded-lg p-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-800">📅 Feriados</h3>
                        <p class="mt-1 text-sm text-gray-500">Nesses dias o prazo não corre. Cadastre também os feriados estaduais e municipais.</p>
                    </div>
                    <div class="flex gap-2">
                        @foreach ([now()->year, now()->year + 1] as $year)
                            <form method="POST" action="{{ route('admin.service-settings.holidays.national') }}">
                                @csrf
                                <input type="hidden" name="year" value="{{ $year }}">
                                <button class="btn-secondary">+ Nacionais {{ $year }}</button>
                            </form>
                        @endforeach
                    </div>
                </div>

                <form method="POST" action="{{ route('admin.service-settings.holidays.store') }}" class="mt-4 flex flex-wrap items-end gap-3">
                    @csrf
                    <div>
                        <label for="date" class="form-label">Data</label>
                        <input id="date" name="date" type="date" max="9999-12-31" value="{{ old('date') }}" required class="form-control">
                    </div>
                    <div class="min-w-[14rem] grow">
                        <label for="name" class="form-label">Nome</label>
                        <input id="name" name="name" value="{{ old('name') }}" required maxlength="100" placeholder="Aniversário da cidade" class="form-control">
                    </div>
                    <button class="btn-primary">Adicionar</button>
                </form>
                <x-input-error :messages="$errors->get('date')" class="mt-1" />
                <x-input-error :messages="$errors->get('name')" class="mt-1" />

                <ul class="mt-4 divide-y divide-gray-100 text-sm">
                    @forelse ($holidays as $holiday)
                        <li @class(['flex items-center justify-between gap-3 py-2', 'opacity-50' => $holiday->date->isPast() && ! $holiday->date->isToday()])>
                            <span>
                                <span class="font-mono text-gray-500">{{ $holiday->date->format('d/m/Y') }}</span>
                                <span class="ms-2 text-gray-400">{{ ucfirst($holiday->date->translatedFormat('D')) }}</span>
                                <span class="ms-2 text-gray-800">{{ $holiday->name }}</span>
                            </span>
                            <form method="POST" action="{{ route('admin.service-settings.holidays.destroy', $holiday) }}" onsubmit="return confirm('Remover {{ $holiday->name }}?')">
                                @csrf @method('DELETE')
                                <button class="text-xs font-medium text-red-600 hover:text-red-800">Remover</button>
                            </form>
                        </li>
                    @empty
                        <li class="py-6 text-center text-gray-500">Nenhum feriado cadastrado. Use “+ Nacionais” para começar.</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
</x-app-layout>
