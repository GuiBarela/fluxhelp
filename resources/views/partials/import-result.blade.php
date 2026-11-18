{{-- Resultado de importação de planilha (vem da sessão "import"). --}}
@if ($import = session('import'))
    @if ($import['errors'])
        <section class="rounded-lg border border-red-200 bg-red-50 p-5">
            <h3 class="font-semibold text-red-800">Nada foi importado — corrija {{ count($import['errors']) === 1 ? 'a linha abaixo' : 'as '.count($import['errors']).' linhas abaixo' }} e envie de novo</h3>
            <ul class="mt-3 max-h-80 space-y-1 overflow-y-auto text-sm text-red-800">
                @foreach ($import['errors'] as $line => $messages)
                    <li><span class="font-mono font-semibold">Linha {{ $line }}:</span> {{ implode(' ', $messages) }}</li>
                @endforeach
            </ul>
        </section>
    @else
        <section class="rounded-lg border border-green-200 bg-green-50 p-5">
            <h3 class="font-semibold text-green-800">Importação concluída</h3>
            <dl class="mt-3 grid grid-cols-3 gap-4 text-center">
                <div><dt class="text-xs text-green-700">Novos</dt><dd class="text-2xl font-semibold text-green-800">{{ $import['created'] }}</dd></div>
                <div><dt class="text-xs text-green-700">Atualizados</dt><dd class="text-2xl font-semibold text-green-800">{{ $import['updated'] }}</dd></div>
                <div><dt class="text-xs text-green-700">Ignorados</dt><dd class="text-2xl font-semibold text-green-800">{{ $import['skipped'] }}</dd></div>
            </dl>
        </section>
    @endif

    @if ($import['warnings'])
        <section class="rounded-lg border border-amber-200 bg-amber-50 p-5">
            <h3 class="font-semibold text-amber-800">Avisos ({{ count($import['warnings']) }})</h3>
            <ul class="mt-3 max-h-60 space-y-1 overflow-y-auto text-sm text-amber-800">
                @foreach ($import['warnings'] as $line => $messages)
                    <li><span class="font-mono font-semibold">Linha {{ $line }}:</span> {{ implode(' ', $messages) }}</li>
                @endforeach
            </ul>
        </section>
    @endif
@endif
