@php
    use App\Models\License;
    $money = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $used = $license->seatsUsed();
@endphp

<x-inventory-layout :title="$license->name">
    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Dados da licença --}}
        <section class="card space-y-4 rounded-lg p-6 lg:col-span-1">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <h3 class="text-lg font-semibold text-gray-900">{{ $license->name }}</h3>
                    <p class="text-sm text-gray-500">{{ $license->vendor ?? '—' }} · {{ License::KINDS[$license->kind] ?? $license->kind }}</p>
                </div>
                <a href="{{ route('licenses.edit', $license) }}" class="btn-secondary">Editar</a>
            </div>

            <dl class="space-y-2 text-sm">
                <div class="flex justify-between gap-2"><dt class="text-gray-500">Vagas</dt>
                    <dd @class(['font-semibold', 'text-red-600' => $license->isFull(), 'text-gray-900' => ! $license->isFull()])>
                        {{ $used }} em uso {{ $license->seats !== null ? "de {$license->seats}" : '(ilimitada)' }}
                    </dd></div>
                <div class="flex justify-between gap-2"><dt class="text-gray-500">Valor</dt>
                    <dd class="text-gray-900">{{ $license->cost !== null ? $money($license->cost).' '.(License::BILLING[$license->billing] ?? '') : '—' }}</dd></div>
                <div class="flex justify-between gap-2"><dt class="text-gray-500">Compra</dt><dd class="text-gray-900">{{ $license->purchased_at?->format('d/m/Y') ?? '—' }}</dd></div>
                <div class="flex justify-between gap-2"><dt class="text-gray-500">Vencimento</dt>
                    <dd @class(['text-gray-900', 'font-semibold text-red-600' => $license->urgency() === 'vencido', 'font-semibold text-amber-600' => $license->urgency() === 'proximo'])>
                        {{ $license->expires_at?->format('d/m/Y') ?? '—' }}
                    </dd></div>
            </dl>

            @if ($license->license_key)
                <div x-data="{ show: false }" class="rounded-md border border-gray-200 bg-gray-50 p-3">
                    <div class="flex items-center justify-between gap-2 text-xs font-semibold uppercase tracking-wide text-gray-500">
                        Chave / serial 🔒
                        <button type="button" class="link normal-case" @click="show = ! show" x-text="show ? 'Esconder' : 'Mostrar'"></button>
                    </div>
                    <template x-if="show">
                        <p class="mt-2 break-all font-mono text-sm text-gray-900">{{ $license->license_key }}</p>
                    </template>
                    <p x-show="! show" class="mt-2 font-mono text-sm text-gray-400">••••••••••••••••</p>
                </div>
            @endif

            @if ($license->notes)
                <p class="whitespace-pre-line text-sm text-gray-600">{{ $license->notes }}</p>
            @endif
        </section>

        {{-- Atribuições --}}
        <section class="card overflow-hidden rounded-lg lg:col-span-2">
            <div class="border-b border-gray-100 px-5 py-3">
                <h3 class="font-semibold text-gray-800">Quem está usando <span class="text-sm font-normal text-gray-500">({{ $used }})</span></h3>
            </div>

            @unless ($license->isFull())
                <form method="POST" action="{{ route('licenses.assign', $license) }}" class="grid gap-3 border-b border-gray-100 bg-gray-50/60 px-5 py-4 sm:grid-cols-7"
                      x-data="{ to: @js(old('asset_id') ? 'asset' : 'employee') }">
                    @csrf
                    <div class="sm:col-span-2">
                        <label class="form-label" for="to">Atribuir a</label>
                        <select id="to" x-model="to" class="form-control">
                            <option value="employee">Pessoa</option>
                            <option value="asset">Equipamento</option>
                        </select>
                    </div>
                    <div class="sm:col-span-3" x-show="to === 'employee'">
                        <label class="form-label" for="employee_id">Pessoa</label>
                        <select id="employee_id" name="employee_id" class="form-control" :disabled="to !== 'employee'">
                            <option value="">Escolha…</option>
                            @foreach ($employees as $employee)
                                <option value="{{ $employee->id }}" @selected((string) old('employee_id') === (string) $employee->id)>{{ $employee->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-3" x-show="to === 'asset'">
                        <label class="form-label" for="asset_id">Equipamento</label>
                        <select id="asset_id" name="asset_id" class="form-control" :disabled="to !== 'asset'">
                            <option value="">Escolha…</option>
                            @foreach ($assets as $asset)
                                <option value="{{ $asset->id }}" @selected((string) old('asset_id') === (string) $asset->id)>{{ $asset->tag }} — {{ $asset->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex items-end sm:col-span-2">
                        <button class="btn-primary w-full">Atribuir</button>
                    </div>
                    <div class="sm:col-span-7">
                        <input name="notes" value="{{ old('notes') }}" maxlength="255" class="form-control" placeholder="Observação (opcional): e-mail da conta, versão instalada…" aria-label="Observação">
                        <x-input-error :messages="array_merge($errors->get('assign'), $errors->get('employee_id'), $errors->get('asset_id'))" class="mt-1" />
                    </div>
                </form>
            @else
                <div class="border-b border-gray-100 bg-red-50 px-5 py-3 text-sm text-red-700">
                    Todas as vagas estão em uso. Libere uma abaixo ou aumente a quantidade em “Editar”.
                    <x-input-error :messages="$errors->get('assign')" class="mt-1" />
                </div>
            @endunless

            <ul class="divide-y divide-gray-100">
                @forelse ($license->assignments as $assignment)
                    <li class="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                        <div>
                            <span class="me-1">{{ $assignment->employee_id ? '👤' : '💻' }}</span>
                            @if ($assignment->asset)
                                <a href="{{ route('assets.show', $assignment->asset) }}" class="font-medium text-gray-900 hover:text-indigo-600">{{ $assignment->holderName() }}</a>
                            @else
                                <span class="font-medium text-gray-900">{{ $assignment->holderName() }}</span>
                            @endif
                            @if ($assignment->notes)<div class="text-xs text-gray-500">{{ $assignment->notes }}</div>@endif
                            <div class="text-xs text-gray-400">desde {{ $assignment->created_at->format('d/m/Y') }}</div>
                        </div>
                        <form method="POST" action="{{ route('licenses.unassign', [$license, $assignment]) }}"
                              onsubmit="return confirm({{ \Illuminate\Support\Js::from('Liberar a vaga de '.$assignment->holderName().'?') }})">
                            @csrf @method('DELETE')
                            <button class="text-sm font-medium text-red-600 hover:text-red-800">Liberar</button>
                        </form>
                    </li>
                @empty
                    <li class="px-5 py-10 text-center text-sm text-gray-500">Ninguém usando ainda.</li>
                @endforelse
            </ul>
        </section>
    </div>

    <p class="text-xs"><a href="{{ route('licenses.index') }}" class="link">&larr; Todas as licenças</a></p>
</x-inventory-layout>
