@php
    $me = Auth::user();
    $span = ($dayEnd - $dayStart) * 60; // minutos exibidos na linha do tempo
    $pos = function ($booking) use ($date, $dayStart, $span) {
        $windowStart = $date->copy()->setTime($dayStart, 0);
        $from = max(0, $windowStart->diffInMinutes($booking->starts_at, false));
        $to = min($span, $windowStart->diffInMinutes($booking->ends_at, false));
        return ['left' => $from / $span * 100, 'width' => max(($to - $from) / $span * 100, 1.5)];
    };
    $isToday = $date->isToday();
    $nowPct = $isToday ? ($date->copy()->setTime($dayStart, 0)->diffInMinutes(now(), false) / $span * 100) : null;
@endphp

<x-app-layout>
    <x-slot name="title">Salas</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Salas de reunião e treinamento</h2>
                <p class="mt-1 text-sm text-gray-500">Veja a agenda do dia e reserve um horário.</p>
            </div>
            <form method="GET" class="flex items-center gap-2">
                <a href="{{ route('rooms.index', ['data' => $date->copy()->subDay()->toDateString()]) }}" class="btn-secondary px-3" aria-label="Dia anterior">&larr;</a>
                <input type="date" max="9999-12-31" name="data" value="{{ $date->toDateString() }}" onchange="this.form.submit()" class="form-control w-auto" aria-label="Data">
                <a href="{{ route('rooms.index', ['data' => $date->copy()->addDay()->toDateString()]) }}" class="btn-secondary px-3" aria-label="Próximo dia">&rarr;</a>
                @unless ($isToday)
                    <a href="{{ route('rooms.index') }}" class="btn-secondary">Hoje</a>
                @endunless
            </form>
        </div>
    </x-slot>

    <script>
        /**
         * Agenda de salas: pop-up da reserva + clicar/arrastar na linha de uma sala para escolher
         * o horário (de 15 em 15 min). O horário escolhido vai para o formulário "Nova reserva".
         */
        window.roomAgenda = (cfg) => ({
            room: cfg.room,
            viewDate: cfg.viewDate,
            open: false,
            sel: {},
            pick: null,      // { room, from, to } em minutos desde 00:00
            dragging: false,
            show(b) { this.sel = b; this.open = true; this.$nextTick(() => this.$refs.fechar.focus()); },

            minuteAt(event, lane) {
                const rect = lane.getBoundingClientRect();
                const frac = Math.min(1, Math.max(0, (event.clientX - rect.left) / rect.width));
                return Math.round((cfg.dayStart * 60 + frac * cfg.span) / 15) * 15;
            },
            startPick(event, room) {
                if (! cfg.canBook || event.button > 0 || event.target.closest('button')) return;
                const lane = event.currentTarget;
                const at = Math.floor(this.minuteAt(event, lane) / 15) * 15;
                // No toque, só marca 1h (arrastar rolaria a agenda); no mouse, arrasta.
                this.pick = { room, lane, anchor: at, from: at, to: Math.min(at + 60, cfg.dayEnd * 60) };
                this.dragging = event.pointerType === 'mouse';
                if (! this.dragging) this.apply();
            },
            movePick(event) {
                if (! this.dragging) return;
                const at = this.minuteAt(event, this.pick.lane);
                this.pick.from = Math.min(this.pick.anchor, at);
                this.pick.to = Math.max(this.pick.anchor + 15, at);
            },
            endPick() {
                if (! this.dragging) return;
                this.dragging = false;
                if (this.pick.to - this.pick.from === 15) this.pick.to = Math.min(this.pick.from + 60, cfg.dayEnd * 60); // clique simples = 1h
                this.apply();
            },
            apply() {
                const hhmm = (m) => String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0');
                this.room = String(this.pick.room);
                this.$refs.date.value = this.viewDate;
                this.$refs.start.value = hhmm(this.pick.from);
                this.$refs.end.value = hhmm(this.pick.to);
                this.$refs.form.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                this.$refs.title.focus({ preventScroll: true });
            },
            pickStyle(room) {
                if (! this.pick || String(this.pick.room) !== String(room)) return 'display: none';
                const left = (this.pick.from - cfg.dayStart * 60) / cfg.span * 100;
                return `left: ${left}%; width: ${(this.pick.to - this.pick.from) / cfg.span * 100}%`;
            },
            pickLabel() {
                if (! this.pick) return '';
                const hhmm = (m) => String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0');
                return hhmm(this.pick.from) + '–' + hhmm(this.pick.to);
            },
        });
    </script>

    <div class="py-8" x-data="roomAgenda(@js([
             'room' => (string) old('room_id', $rooms->first()?->id),
             'viewDate' => $date->toDateString(),
             'dayStart' => $dayStart,
             'dayEnd' => $dayEnd,
             'span' => $span,
             'canBook' => ! $date->isBefore(today()),
         ]))"
         @keydown.escape.window="open = false"
         @pointermove.window="movePick($event)"
         @pointerup.window="endPick()">
        <div class="max-w-7xl mx-auto grid gap-6 px-4 sm:px-6 lg:grid-cols-4 lg:px-8">

            {{-- Agenda do dia --}}
            <section class="card overflow-hidden rounded-lg lg:col-span-3">
                <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">
                    {{ ucfirst($date->translatedFormat('l, d \d\e F \d\e Y')) }}
                </h3>

                @if ($rooms->isEmpty())
                    <p class="px-5 py-12 text-center text-sm text-gray-500">
                        Nenhuma sala cadastrada.
                        @if ($me->isAdmin()) <a href="{{ route('admin.rooms.index') }}" class="link">Cadastrar salas</a> @endif
                    </p>
                @else
                    <div class="overflow-x-auto">
                        <div class="min-w-[48rem] p-5">
                            {{-- Régua de horas --}}
                            <div class="flex">
                                <div class="w-40 shrink-0"></div>
                                <div class="relative h-6 flex-1">
                                    @for ($h = $dayStart; $h <= $dayEnd; $h++)
                                        <span class="absolute -translate-x-1/2 text-xs text-gray-400" style="left: {{ ($h - $dayStart) / ($dayEnd - $dayStart) * 100 }}%">{{ sprintf('%02d', $h) }}h</span>
                                    @endfor
                                </div>
                            </div>

                            @foreach ($rooms as $room)
                                <div class="flex items-stretch border-t border-gray-100 py-2">
                                    <div class="w-40 shrink-0 pe-3">
                                        <div class="text-sm font-medium text-gray-900">{{ $room->name }}</div>
                                        <div class="text-xs text-gray-500">
                                            {{ $room->kind === 'treinamento' ? 'Treinamento' : 'Reunião' }}@if($room->capacity) · {{ $room->capacity }} lugares @endif
                                        </div>
                                        <button type="button" @click="room = '{{ $room->id }}'; $refs.form.scrollIntoView({ behavior: 'smooth' }); $refs.title.focus()" class="mt-1 text-xs font-medium text-indigo-600 hover:underline">Reservar</button>
                                    </div>

                                    <div @class(['relative h-16 flex-1 select-none rounded-md bg-gray-50', 'cursor-crosshair' => ! $date->isBefore(today())])
                                         @pointerdown="startPick($event, '{{ $room->id }}')">
                                        {{-- linhas das horas --}}
                                        @for ($h = $dayStart + 1; $h < $dayEnd; $h++)
                                            <div class="absolute inset-y-0 border-s border-gray-200/70" style="left: {{ ($h - $dayStart) / ($dayEnd - $dayStart) * 100 }}%"></div>
                                        @endfor

                                        {{-- horário escolhido com clique/arraste --}}
                                        <div class="pointer-events-none absolute inset-y-1 z-10 flex items-center justify-center rounded-md bg-indigo-500/25 text-xs font-semibold text-indigo-900 ring-2 ring-indigo-500"
                                             :style="pickStyle('{{ $room->id }}')" style="display: none">
                                            <span class="truncate px-1" x-text="pickLabel()"></span>
                                        </div>

                                        {{-- agora --}}
                                        @if ($nowPct !== null && $nowPct >= 0 && $nowPct <= 100)
                                            <div class="absolute inset-y-0 z-10 border-s-2 border-red-400" style="left: {{ $nowPct }}%" title="Agora"></div>
                                        @endif

                                        @foreach ($room->bookings as $b)
                                            @php($p = $pos($b))
                                            @php($mine = $b->user_id === $me->id)
                                            <button type="button" @click="show(@js($b->summary($me)))" @class([
                                                    'group absolute inset-y-1 z-20 overflow-hidden rounded-md px-2 py-1 text-left text-xs shadow-sm transition hover:z-30 hover:shadow-md hover:ring-2 hover:ring-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500',
                                                    'bg-indigo-500 text-black' => $mine,
                                                    'bg-sky-200 text-sky-900' => ! $mine,
                                                ])
                                                 style="left: {{ $p['left'] }}%; width: {{ $p['width'] }}%"
                                                 title="Ver detalhes: {{ $b->starts_at->format('H:i') }}–{{ $b->ends_at->format('H:i') }} · {{ $b->title }} · {{ $b->user->name }}">
                                                <span class="block truncate font-semibold">{{ $b->title }}</span>
                                                <span class="block truncate opacity-80">{{ $b->starts_at->format('H:i') }}–{{ $b->ends_at->format('H:i') }} · {{ $b->user->name }}</span>
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <p class="border-t border-gray-100 px-5 py-2 text-xs text-gray-500">
                        @unless ($date->isBefore(today()))
                            Clique ou arraste numa linha vazia para escolher o horário ·
                        @endunless
                        Clique numa reserva para ver os detalhes ·
                        <span class="ms-1 me-1 inline-block h-2 w-3 rounded-sm bg-indigo-500 align-middle"></span> suas reservas
                        <span class="ms-3 me-1 inline-block h-2 w-3 rounded-sm bg-sky-200 align-middle"></span> outras reservas
                        <span class="ms-3 me-1 inline-block h-3 border-s-2 border-red-400 align-middle"></span> agora
                    </p>
                @endif
            </section>

            {{-- Nova reserva + minhas reservas --}}
            <aside class="space-y-6">
                <form x-ref="form" method="POST" action="{{ route('bookings.store') }}" class="card space-y-4 rounded-lg p-5">
                    @csrf
                    <h3 class="font-semibold text-gray-800">Nova reserva</h3>

                    <div>
                        <label for="room_id" class="form-label">Sala</label>
                        <select id="room_id" name="room_id" x-model="room" required class="form-control">
                            @foreach ($rooms as $room)
                                <option value="{{ $room->id }}">{{ $room->name }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('room_id')" class="mt-1" />
                    </div>

                    <div>
                        <label for="title" class="form-label">Assunto</label>
                        <input id="title" x-ref="title" name="title" value="{{ old('title') }}" required maxlength="150" placeholder="Reunião de alinhamento" class="form-control">
                        <x-input-error :messages="$errors->get('title')" class="mt-1" />
                    </div>

                    <div>
                        <label for="date" class="form-label">Data</label>
                        <input id="date" x-ref="date" name="date" type="date" max="9999-12-31" value="{{ old('date', $date->isPast() && ! $isToday ? today()->toDateString() : $date->toDateString()) }}" min="{{ today()->toDateString() }}" required class="form-control">
                        <x-input-error :messages="$errors->get('date')" class="mt-1" />
                    </div>

                    <div class="grid grid-cols-2 gap-3 lg:grid-cols-1 xl:grid-cols-2">
                        <div>
                            <label for="start" class="form-label">Início</label>
                            <input id="start" x-ref="start" name="start" type="time" step="900" value="{{ old('start', '09:00') }}" required class="form-control">
                        </div>
                        <div>
                            <label for="end" class="form-label">Término</label>
                            <input id="end" x-ref="end" name="end" type="time" step="900" value="{{ old('end', '10:00') }}" required class="form-control">
                        </div>
                    </div>
                    <x-input-error :messages="$errors->get('start')" />
                    <x-input-error :messages="$errors->get('end')" />

                    <div>
                        <label for="notes" class="form-label">Observações</label>
                        <textarea id="notes" name="notes" rows="2" class="form-control" placeholder="Precisa de projetor, café…">{{ old('notes') }}</textarea>
                    </div>

                    <button type="submit" class="btn-primary w-full" @disabled($rooms->isEmpty())>Reservar</button>
                </form>

                <section class="card rounded-lg p-5">
                    <h3 class="mb-3 font-semibold text-gray-800">Minhas próximas reservas</h3>
                    <ul class="space-y-3">
                        @forelse ($myBookings as $b)
                            <li class="flex items-start justify-between gap-2 text-sm">
                                <button type="button" @click="show(@js($b->summary($me)))" class="min-w-0 text-left hover:text-indigo-700">
                                    <span class="block truncate font-medium text-gray-900">{{ $b->title }}</span>
                                    <span class="block text-xs text-gray-500">{{ $b->room->name }} · {{ $b->starts_at->format('d/m H:i') }}–{{ $b->ends_at->format('H:i') }}</span>
                                </button>
                                <form method="POST" action="{{ route('bookings.destroy', $b) }}" onsubmit="return confirm('Cancelar esta reserva?')">
                                    @csrf @method('DELETE')
                                    <button class="text-xs font-medium text-red-600 hover:text-red-800">Cancelar</button>
                                </form>
                            </li>
                        @empty
                            <li class="text-sm text-gray-500">Você não tem reservas futuras.</li>
                        @endforelse
                    </ul>
                </section>

                @if ($me->isAdmin() && $rooms->flatMap->bookings->isNotEmpty())
                    <section class="card rounded-lg p-5">
                        <h3 class="mb-3 font-semibold text-gray-800">Reservas do dia (admin)</h3>
                        <ul class="space-y-2">
                            @foreach ($rooms->flatMap->bookings->sortBy('starts_at') as $b)
                                <li class="flex items-start justify-between gap-2 text-xs">
                                    <button type="button" @click="show(@js($b->summary($me)))" class="min-w-0 text-left hover:text-indigo-700"><span class="font-medium">{{ $b->starts_at->format('H:i') }}</span> {{ $b->title }} <span class="text-gray-500">· {{ $b->user->name }}</span></button>
                                    <form method="POST" action="{{ route('bookings.destroy', $b) }}" onsubmit="return confirm('Cancelar a reserva de {{ $b->user->name }}?')">
                                        @csrf @method('DELETE')
                                        <button class="font-medium text-red-600 hover:text-red-800">Cancelar</button>
                                    </form>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </aside>
        </div>

        {{-- Pop-up: resumo da reserva --}}
        <div x-show="open" x-cloak x-transition.opacity.duration.150ms
             class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-center"
             role="dialog" aria-modal="true" aria-labelledby="reserva-titulo">
            <div class="fixed inset-0 bg-black/50" @click="open = false" aria-hidden="true"></div>

                <div class="relative w-full max-w-md overflow-hidden rounded-lg bg-white shadow-xl">
                    <div class="h-1.5" :class="sel.mine ? 'bg-indigo-500' : 'bg-sky-400'"></div>

                    <div class="p-6">
                        <div class="flex items-start justify-between gap-4">
                            <div class="min-w-0">
                                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500" x-text="sel.state"></p>
                                <h3 id="reserva-titulo" class="mt-1 text-lg font-semibold text-gray-900" x-text="sel.title"></h3>
                            </div>
                            <button type="button" x-ref="fechar" @click="open = false" class="-me-2 -mt-1 rounded-full p-2 text-gray-400 hover:bg-gray-100 hover:text-gray-600" aria-label="Fechar">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>

                        <dl class="mt-5 space-y-4 text-sm">
                            <div class="flex gap-3">
                                <dt class="w-5 shrink-0 text-center" aria-label="Quando">🕒</dt>
                                <dd>
                                    <div class="font-medium text-gray-900" x-text="sel.date"></div>
                                    <div class="text-gray-600"><span x-text="sel.time"></span> <span class="text-gray-400">·</span> <span x-text="sel.duration"></span></div>
                                </dd>
                            </div>

                            <div class="flex gap-3">
                                <dt class="w-5 shrink-0 text-center" aria-label="Sala">🚪</dt>
                                <dd>
                                    <div class="font-medium text-gray-900" x-text="sel.room"></div>
                                    <div class="text-gray-600" x-text="sel.roomInfo"></div>
                                    <div class="text-xs text-gray-500" x-show="sel.resources" x-text="sel.resources"></div>
                                </dd>
                            </div>

                            <div class="flex gap-3">
                                <dt class="w-5 shrink-0 text-center" aria-label="Reservado por">👤</dt>
                                <dd class="min-w-0">
                                    <div class="font-medium text-gray-900"><span x-text="sel.by"></span> <span x-show="sel.mine" class="badge ms-1 bg-indigo-100 text-indigo-800">você</span></div>
                                    <div class="text-gray-600" x-show="sel.dept" x-text="sel.dept"></div>
                                    <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-xs">
                                        <span x-show="sel.extension" class="text-gray-600">Ramal <span class="rounded bg-gray-100 px-1.5 py-0.5 font-mono text-gray-800" x-text="sel.extension"></span></span>
                                        <a x-show="sel.phone" :href="'tel:' + (sel.phone || '').replace(/[^0-9+]/g, '')" class="link font-normal" x-text="sel.phone"></a>
                                        <a :href="'mailto:' + sel.email" class="link truncate font-normal" x-text="sel.email"></a>
                                    </div>
                                </dd>
                            </div>

                            <div class="flex gap-3" x-show="sel.notes">
                                <dt class="w-5 shrink-0 text-center" aria-label="Observações">📝</dt>
                                <dd class="whitespace-pre-line text-gray-700" x-text="sel.notes"></dd>
                            </div>
                        </dl>

                        <p class="mt-5 text-xs text-gray-400" x-show="sel.createdAt">Reservado em <span x-text="sel.createdAt"></span></p>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 bg-gray-50 px-6 py-3">
                        <div>
                            <form x-show="sel.canCancel" method="POST" :action="sel.cancelUrl"
                                  @submit="if (! confirm('Cancelar a reserva “' + sel.title + '”?')) $event.preventDefault()">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-sm font-medium text-red-600 hover:text-red-800">Cancelar reserva</button>
                            </form>
                        </div>
                        <div class="flex gap-2">
                            <a :href="sel.dayUrl" x-show="sel.day !== viewDate" class="btn-secondary">Ver no dia</a>
                            <button type="button" @click="open = false" class="btn-primary">Fechar</button>
                        </div>
                    </div>
                </div>
        </div>
    </div>
</x-app-layout>
