<x-app-layout>
    <x-slot name="title">Tipos de pedido</x-slot>
    <x-slot name="header">
        <a href="{{ route('sector-requests.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Pedidos aos setores</a>
        <h2 class="mt-1 font-semibold text-xl text-gray-800 leading-tight">Tipos de pedido</h2>
        <p class="mt-1 text-sm text-gray-500">O que cada setor atende e em quanto tempo. Um setor passa a receber pedidos quando tem pelo menos um tipo ativo. Quem é do setor atende a fila.</p>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto space-y-6 px-4 sm:px-6 lg:px-8">
            @foreach ($sectors as $sector)
                <section class="card overflow-hidden rounded-lg">
                    <h3 class="border-b border-gray-100 bg-gray-50 px-5 py-3 font-semibold text-gray-800">{{ $sector->name }}</h3>
                    <div class="divide-y divide-gray-100">
                        @foreach ($sector->requestTypes as $type)
                            <form method="POST" action="{{ route('sector-requests.types.update', $type) }}" class="grid items-center gap-2 px-5 py-3 sm:grid-cols-[1fr_1.5fr_7rem_auto_auto]">
                                @csrf @method('PUT')
                                <input name="name" value="{{ $type->name }}" required maxlength="255" class="form-control py-1.5" aria-label="Nome">
                                <input name="description" value="{{ $type->description }}" maxlength="500" placeholder="Explicação (opcional)" class="form-control py-1.5" aria-label="Descrição">
                                <input name="sla_hours" type="number" min="1" max="2000" value="{{ $type->sla_hours }}" placeholder="prazo (h)" class="form-control py-1.5" aria-label="Prazo em horas">
                                <label class="inline-flex items-center gap-1.5 text-sm"><input type="checkbox" name="active" value="1" @checked($type->active) class="rounded border-gray-300 text-indigo-600"> ativo</label>
                                <button class="btn-secondary px-3 py-1.5 text-sm">Salvar</button>
                                <p class="text-xs text-gray-400 sm:col-span-5">{{ $type->requests_count }} pedido(s) deste tipo</p>
                            </form>
                        @endforeach

                        <form method="POST" action="{{ route('sector-requests.types.store') }}" class="grid items-center gap-2 bg-indigo-50/40 px-5 py-3 sm:grid-cols-[1fr_1.5fr_7rem_auto]">
                            @csrf
                            <input type="hidden" name="sector_id" value="{{ $sector->id }}">
                            <input name="name" required maxlength="255" placeholder="Novo tipo (ex.: Declaração de vínculo)" class="form-control py-1.5" aria-label="Nome do novo tipo">
                            <input name="description" maxlength="500" placeholder="Explicação (opcional)" class="form-control py-1.5" aria-label="Descrição do novo tipo">
                            <input name="sla_hours" type="number" min="1" max="2000" placeholder="prazo (h)" class="form-control py-1.5" aria-label="Prazo em horas do novo tipo">
                            <button class="btn-primary px-3 py-1.5 text-sm">+ Adicionar</button>
                        </form>
                    </div>
                </section>
            @endforeach
            <x-input-error :messages="$errors->all()" />
            <p class="text-xs text-gray-500">Prazo em horas corridas (24 = 1 dia). Sem prazo, o pedido não fica “atrasado”. Desativar um tipo tira ele da lista sem apagar o histórico.</p>
        </div>
    </div>
</x-app-layout>
