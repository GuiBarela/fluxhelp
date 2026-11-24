@php
    use App\Models\VehicleEvent;
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $due = $vehicle->dueItems(60);
@endphp

<x-app-layout>
    <x-slot name="title">{{ $vehicle->plate }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <a href="{{ route('vehicles.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Frota</a>
                <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $vehicle->plate }} <span class="font-normal text-gray-500">{{ $vehicle->model }}</span></h2>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-sm text-gray-600">
                    <span class="badge {{ $vehicle->statusClasses() }}">{{ $vehicle->statusLabel() }}</span>
                    {{ number_format($vehicle->km, 0, ',', '.') }} km · {{ $vehicle->driver?->name ?? 'sem motorista' }}{{ $vehicle->sector ? " · {$vehicle->sector->name}" : '' }}
                </div>
            </div>
            @if ($manages)<a href="{{ route('vehicles.edit', $vehicle) }}" class="btn-secondary">Editar</a>@endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-6xl mx-auto grid gap-6 px-4 sm:px-6 lg:grid-cols-3 lg:px-8">
            <aside class="space-y-6">
                <section class="card rounded-lg p-5">
                    <h3 class="mb-3 font-semibold text-gray-800">Vencimentos</h3>
                    <dl class="space-y-2 text-sm">
                        @foreach (['Seguro' => $vehicle->insurance_until, 'Licenciamento / IPVA' => $vehicle->licensing_due, 'Próxima revisão' => $vehicle->next_service_on] as $label => $d)
                            <div class="flex justify-between gap-3">
                                <dt class="text-gray-500">{{ $label }}</dt>
                                <dd @class(['font-medium text-red-600' => $d?->lt(today()), 'text-amber-600' => $d && ! $d->lt(today()) && $d->lte(today()->addDays(30)), 'text-gray-900' => ! $d || $d->gt(today()->addDays(30))])>{{ $d?->format('d/m/Y') ?? '—' }}</dd>
                            </div>
                        @endforeach
                        @if ($vehicle->next_service_km)
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">Revisão aos</dt><dd @class(['font-medium text-red-600' => $vehicle->km >= $vehicle->next_service_km])>{{ number_format($vehicle->next_service_km, 0, ',', '.') }} km</dd></div>
                        @endif
                    </dl>
                    @if ($vehicle->notes)<p class="mt-3 whitespace-pre-line border-t border-gray-100 pt-3 text-sm text-gray-700">{{ $vehicle->notes }}</p>@endif
                </section>

                @if ($manages)
                    <form method="POST" action="{{ route('vehicles.event', $vehicle) }}" class="card space-y-3 rounded-lg p-5" x-data="{ type: @js(old('type', 'km')) }">
                        @csrf
                        <h3 class="font-semibold text-gray-800">Registrar</h3>
                        <select name="type" x-model="type" class="form-control" aria-label="Tipo">
                            @foreach (VehicleEvent::TYPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                        </select>
                        <input name="happened_on" type="date" required value="{{ old('happened_on', today()->format('Y-m-d')) }}" class="form-control" aria-label="Data">
                        <input name="km" type="number" min="0" placeholder="Km no painel" value="{{ old('km') }}" class="form-control" aria-label="Km">
                        <input name="cost" type="number" step="0.01" min="0" placeholder="Valor (R$)" x-show="type !== 'km' && type !== 'motorista'" class="form-control" aria-label="Valor">
                        <select name="employee_id" x-show="['multa', 'motorista', 'sinistro'].includes(type)" class="form-control" aria-label="Motorista">
                            <option value="" x-text="type === 'motorista' ? 'Novo motorista…' : 'Quem dirigia…'"></option>
                            @foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->name }}</option>@endforeach
                        </select>
                        <input name="due_on" type="date" x-show="type === 'multa'" class="form-control" aria-label="Vencimento da multa" title="Vencimento da multa">
                        <div x-show="type === 'revisao'" class="grid grid-cols-2 gap-2">
                            <input name="next_service_on" type="date" class="form-control" title="Próxima revisão (data)" aria-label="Próxima revisão (data)">
                            <input name="next_service_km" type="number" min="0" placeholder="Próx. km" class="form-control" aria-label="Próxima revisão (km)">
                        </div>
                        <input name="description" maxlength="1000" placeholder="Descrição (opcional)" class="form-control" aria-label="Descrição">
                        @foreach (['km', 'employee_id', 'happened_on'] as $f)<x-input-error :messages="$errors->get($f)" />@endforeach
                        <button class="btn-primary w-full">Registrar</button>
                    </form>
                @endif
            </aside>

            <section class="card overflow-hidden rounded-lg lg:col-span-2">
                <h3 class="border-b border-gray-100 px-5 py-3 font-semibold text-gray-800">Histórico</h3>
                <ul class="divide-y divide-gray-100 text-sm">
                    @forelse ($events as $e)
                        <li class="flex flex-wrap justify-between gap-2 px-5 py-2.5">
                            <span>
                                <span class="text-gray-500">{{ $e->happened_on->format('d/m/Y') }}</span> ·
                                <b @class(['text-red-700' => in_array($e->type, ['multa', 'sinistro'], true)])>{{ $e->typeLabel() }}</b>
                                @if ($e->employee) · {{ $e->employee->name }}@endif
                                @if ($e->description) · {{ $e->description }}@endif
                                @if ($e->due_on) · vence {{ $e->due_on->format('d/m') }}@endif
                            </span>
                            <span class="text-gray-600 tabular-nums">
                                @if ($e->km){{ number_format($e->km, 0, ',', '.') }} km @endif
                                @if ($e->cost) · {{ $brl($e->cost) }}@endif
                            </span>
                        </li>
                    @empty
                        <li class="px-5 py-8 text-center text-gray-500">Nenhum registro ainda.</li>
                    @endforelse
                </ul>
                <div class="px-5 py-3">{{ $events->links() }}</div>
            </section>
        </div>
    </div>
</x-app-layout>
