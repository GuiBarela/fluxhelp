@php use App\Support\AttachmentRules; @endphp

<x-app-layout>
    <x-slot name="title">{{ $item->name }}</x-slot>
    <x-slot name="header">
        <div>
            <a href="{{ route('tickets.create') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Voltar</a>
            <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">{{ $item->icon ?: '📋' }} {{ $item->name }}</h2>
            @if ($item->description)<p class="mt-1 text-sm text-gray-500">{{ $item->description }}</p>@endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            @if ($item->requires_approval)
                <div class="rounded-md border border-yellow-200 bg-yellow-50 px-4 py-3 text-sm text-yellow-800">
                    ✋ Este pedido precisa ser aprovado por
                    <b>{{ $approver?->name ?? 'um administrador' }}</b>
                    antes de ir para a TI. Você recebe um e-mail com a decisão.
                </div>
            @endif

            <form method="POST" action="{{ route('service-requests.store', $item) }}" enctype="multipart/form-data" class="card space-y-5 rounded-lg p-6">
                @csrf

                @foreach ($item->fields ?? [] as $i => $field)
                    @php($name = "answers[$i]")
                    @php($id = "answer-$i")
                    @php($old = old("answers.$i"))
                    @php($errorKey = "answers.$i")
                    <div>
                        @if (($field['type'] ?? 'text') === 'checkbox')
                            <label class="inline-flex items-center gap-2 text-sm text-gray-800">
                                <input type="hidden" name="{{ $name }}" value="0">
                                <input type="checkbox" name="{{ $name }}" value="1" @checked($old) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                {{ $field['label'] }} @if (! empty($field['required']))*@endif
                            </label>
                        @else
                            <label for="{{ $id }}" class="form-label">{{ $field['label'] }} @if (! empty($field['required']))*@endif</label>
                            @switch($field['type'] ?? 'text')
                                @case('textarea')
                                    <textarea id="{{ $id }}" name="{{ $name }}" rows="4" @required(! empty($field['required'])) maxlength="5000" class="form-control">{{ $old }}</textarea>
                                    @break
                                @case('select')
                                    <select id="{{ $id }}" name="{{ $name }}" @required(! empty($field['required'])) class="form-control">
                                        <option value="">Selecione…</option>
                                        @foreach ($field['options'] ?? [] as $option)
                                            <option value="{{ $option }}" @selected($old === $option)>{{ $option }}</option>
                                        @endforeach
                                    </select>
                                    @break
                                @case('date')
                                    <input id="{{ $id }}" name="{{ $name }}" type="date" max="9999-12-31" value="{{ $old }}" @required(! empty($field['required'])) class="form-control">
                                    @break
                                @case('number')
                                    <input id="{{ $id }}" name="{{ $name }}" type="number" step="any" value="{{ $old }}" @required(! empty($field['required'])) class="form-control">
                                    @break
                                @case('cpf')
                                    {{-- Máscara 000.000.000-00 enquanto digita (o servidor confere os dígitos) --}}
                                    <input id="{{ $id }}" name="{{ $name }}" value="{{ $old }}" @required(! empty($field['required']))
                                           inputmode="numeric" autocomplete="off" maxlength="14" placeholder="000.000.000-00" class="form-control max-w-xs font-mono"
                                           x-data x-on:input="
                                               const d = $el.value.replace(/\D/g, '').slice(0, 11);
                                               $el.value = d.replace(/^(\d{3})(\d)/, '$1.$2').replace(/^(\d{3})\.(\d{3})(\d)/, '$1.$2.$3').replace(/\.(\d{3})(\d{1,2})$/, '.$1-$2');
                                           ">
                                    @break
                                @default
                                    <input id="{{ $id }}" name="{{ $name }}" value="{{ $old }}" @required(! empty($field['required'])) maxlength="255" class="form-control">
                            @endswitch
                        @endif
                        <x-input-error :messages="$errors->get($errorKey)" class="mt-1" />
                    </div>
                @endforeach

                <div>
                    <label for="details" class="form-label">Observações</label>
                    <textarea id="details" name="details" rows="3" maxlength="5000" class="form-control" placeholder="Algo mais que a TI precise saber (opcional)">{{ old('details') }}</textarea>
                </div>

                <div>
                    <label for="attachments" class="form-label">Anexos</label>
                    <input id="attachments" name="attachments[]" type="file" multiple
                           class="block w-full text-sm text-gray-600 file:me-3 file:rounded-md file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-indigo-700 hover:file:bg-indigo-100">
                    <p class="mt-1 text-xs text-gray-500">Até {{ AttachmentRules::MAX_FILES }} arquivos de {{ AttachmentRules::MAX_KB / 1024 }} MB.</p>
                    <x-input-error :messages="collect($errors->get('attachments.*'))->flatten()->all()" class="mt-1" />
                </div>

                <x-watcher-picker :people="$people" :selected="old('watchers', [])" />

                <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
                    <a href="{{ route('tickets.create') }}" class="btn-secondary">Cancelar</a>
                    <button type="submit" class="btn-primary">{{ $item->requires_approval ? 'Enviar para aprovação' : 'Enviar solicitação' }}</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
