{{--
    Formulário de upload de planilha.
    Parâmetros: $action (rota POST), $templateRoute (nome da rota do modelo), $columns (lista),
                $required (colunas obrigatórias), $help (texto opcional), $options (slot de checkboxes, HTML)
--}}
<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="card space-y-5 rounded-lg p-6"
      x-data="{ name: '' }">
    @csrf

    <div>
        <h3 class="font-semibold text-gray-800">1. Baixe o modelo e preencha</h3>
        <p class="mt-1 text-sm text-gray-500">A 1ª linha deve ter os títulos das colunas. A ordem não importa.</p>
        <div class="mt-3 flex flex-wrap gap-2">
            <a href="{{ route($templateRoute, 'xlsx') }}" class="btn-secondary">⇩ Modelo Excel (.xlsx)</a>
            <a href="{{ route($templateRoute, 'csv') }}" class="btn-secondary">⇩ Modelo CSV</a>
        </div>
        <div class="mt-3 flex flex-wrap gap-1.5">
            @foreach ($columns as $col)
                <span @class(['badge font-mono', 'bg-indigo-100 text-indigo-800' => in_array($col, $required), 'bg-gray-100 text-gray-700' => ! in_array($col, $required)])>
                    {{ $col }}{{ in_array($col, $required) ? ' *' : '' }}
                </span>
            @endforeach
        </div>
        @isset($help)
            <div class="mt-3 text-sm text-gray-600">{!! $help !!}</div>
        @endisset
    </div>

    <div class="border-t border-gray-100 pt-5">
        <h3 class="font-semibold text-gray-800">2. Envie a planilha</h3>
        <label for="file" class="mt-3 flex cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-gray-300 px-6 py-8 text-center hover:border-indigo-400 hover:bg-gray-50">
            <span class="text-3xl">📄</span>
            <span class="mt-2 text-sm font-medium text-gray-800" x-text="name || 'Clique para escolher o arquivo'">Clique para escolher o arquivo</span>
            <span class="mt-1 text-xs text-gray-500">.xlsx ou .csv · até 2 MB · até 2.000 linhas</span>
            <input id="file" name="file" type="file" accept=".xlsx,.csv" required class="sr-only" @change="name = $event.target.files[0]?.name">
        </label>
        <x-input-error :messages="$errors->get('file')" class="mt-2" />
    </div>

    @isset($options)
        <div class="space-y-2 border-t border-gray-100 pt-5">{!! $options !!}</div>
    @endisset

    <div class="flex justify-end gap-2 border-t border-gray-100 pt-5">
        <a href="{{ $back }}" class="btn-secondary">Voltar</a>
        <button type="submit" class="btn-primary">Importar</button>
    </div>
</form>
