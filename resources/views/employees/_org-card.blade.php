{{-- Cartão de uma pessoa no organograma. Variáveis: $person, $teamSize, $canManage --}}
<div class="card print-break-avoid inline-flex min-w-[15rem] max-w-full items-center gap-3 rounded-lg px-3 py-2">
    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-sm font-semibold text-indigo-700" aria-hidden="true">
        {{ Str::upper(Str::substr($person->name, 0, 1)) }}{{ Str::upper(Str::substr(Str::afterLast(trim($person->name), ' '), 0, 1)) }}
    </span>
    <span class="min-w-0 flex-1">
        <span class="block truncate text-sm font-medium text-gray-900">{{ $person->name }}</span>
        <span class="block truncate text-xs text-gray-500">
            {{ collect([$person->job_title, $person->sector?->name])->filter()->join(' · ') ?: '—' }}
        </span>
    </span>
    @if ($person->extension)
        <span class="shrink-0 rounded bg-gray-100 px-1.5 py-0.5 font-mono text-xs text-gray-700" title="Ramal">☎ {{ $person->extension }}</span>
    @endif
    @if ($teamSize > 0)
        <span class="badge shrink-0 bg-indigo-50 text-indigo-700" title="Pessoas que respondem diretamente">{{ $teamSize }}</span>
    @endif
    @if ($canManage)
        <a href="{{ route('employees.edit', $person) }}" class="no-print shrink-0 text-xs text-gray-400 hover:text-indigo-600" title="Editar ficha" onclick="event.stopPropagation()">✎</a>
    @endif
</div>
