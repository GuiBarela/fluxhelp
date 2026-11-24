<x-inventory-layout :title="$asset->tag.' '.$asset->name">
    <div class="grid gap-6 lg:grid-flow-row-dense lg:grid-cols-3">
        <section class="card rounded-lg p-6 lg:col-span-2">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="font-mono text-sm text-gray-500">{{ $asset->tag }}</div>
                    <h3 class="text-xl font-semibold text-gray-900">{{ $asset->name }}</h3>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <span class="badge {{ $asset->status->badgeClasses() }}">{{ $asset->status->label() }}</span>
                        <span class="badge bg-gray-100 text-gray-700">{{ $asset->type->label() }}</span>
                    </div>
                </div>
                <a href="{{ route('assets.edit', $asset) }}" class="btn-secondary">Editar</a>
            </div>

            <dl class="mt-6 grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                @foreach ([
                    'Responsável' => $asset->employee ? $asset->employee->name.($asset->employee->department ? " ({$asset->employee->department})" : '') : null,
                    'Local' => $asset->location,
                    'Marca / modelo' => collect([$asset->brand, $asset->model])->filter()->join(' '),
                    'Nº de série' => $asset->serial_number,
                    'Data de compra' => $asset->purchase_date?->format('d/m/Y'),
                    'Valor' => $asset->purchase_value ? 'R$ '.number_format($asset->purchase_value, 2, ',', '.') : null,
                ] as $label => $value)
                    <div>
                        <dt class="text-gray-500">{{ $label }}</dt>
                        <dd class="mt-0.5 text-gray-900">{{ $value ?: '—' }}</dd>
                    </div>
                @endforeach
                <div>
                    <dt class="text-gray-500">Garantia</dt>
                    <dd class="mt-0.5">
                        @if ($asset->warranty_until)
                            <span @class(['font-medium text-red-600' => $asset->warrantyExpired(), 'text-gray-900' => ! $asset->warrantyExpired()])>
                                {{ $asset->warrantyExpired() ? 'Vencida em' : 'Até' }} {{ $asset->warranty_until->format('d/m/Y') }}
                            </span>
                        @else — @endif
                    </dd>
                </div>
            </dl>

            @if ($asset->specs)
                <div class="mt-6">
                    <h4 class="text-sm font-medium text-gray-500">Configuração</h4>
                    <pre class="mt-1 whitespace-pre-wrap rounded-md bg-gray-50 p-3 font-mono text-xs text-gray-800">{{ $asset->specs }}</pre>
                </div>
            @endif
            @if ($asset->notes)
                <div class="mt-6">
                    <h4 class="text-sm font-medium text-gray-500">Observações</h4>
                    <p class="mt-1 text-sm text-gray-800">{!! nl2br(e($asset->notes)) !!}</p>
                </div>
            @endif
        </section>

        <section class="card overflow-hidden rounded-lg lg:col-span-2">
            <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-gray-100 px-6 py-3">
                <h3 class="font-semibold text-gray-800">Chamados deste equipamento</h3>
                <span class="text-sm text-gray-500">
                    {{ $asset->tickets->count() }} no total
                    @if ($recentTickets > 0) · <b @class(['text-red-600' => $recentTickets >= 3])>{{ $recentTickets }} nos últimos 12 meses</b>@endif
                </span>
            </div>
            @forelse ($asset->tickets as $t)
                <a href="{{ route('tickets.show', $t) }}" class="flex items-center justify-between gap-4 border-b border-gray-50 px-6 py-2.5 text-sm last:border-0 hover:bg-gray-50">
                    <span class="min-w-0 truncate"><span class="text-gray-400">{{ $t->number }}</span> {{ $t->title }}
                        <span class="text-xs text-gray-500">· {{ $t->requester->name }} · {{ $t->created_at->format('d/m/Y') }}</span></span>
                    <x-status-badge :status="$t->status" />
                </a>
            @empty
                <p class="px-6 py-6 text-center text-sm text-gray-500">Nenhum chamado vinculado. Vincule pelo campo “Equipamento” na página do chamado.</p>
            @endforelse
            @if ($recentTickets >= 3)
                <p class="border-t border-red-100 bg-red-50 px-6 py-2 text-xs text-red-800">Equipamento com defeitos frequentes: avalie conserto definitivo ou troca.</p>
            @endif
        </section>

        <section class="card rounded-lg p-6">
            <h3 class="mb-4 font-semibold text-gray-800">Histórico</h3>
            <ol class="space-y-3 border-s border-gray-200 ps-4">
                @forelse ($asset->events as $event)
                    <li class="relative text-sm">
                        <span class="absolute -start-[1.3rem] top-1.5 h-2 w-2 rounded-full bg-indigo-400"></span>
                        <div class="text-gray-800">{{ $event->description }}</div>
                        <div class="text-xs text-gray-500">{{ $event->created_at->format('d/m/Y H:i') }} · {{ $event->user?->name ?? 'Sistema' }}</div>
                    </li>
                @empty
                    <li class="text-sm text-gray-500">Sem registros.</li>
                @endforelse
            </ol>
        </section>
    </div>
</x-inventory-layout>
