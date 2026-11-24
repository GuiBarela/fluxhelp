{{-- Uma pessoa do organograma e (recursivo) a equipe dela. Variáveis: $node, $children, $depth, $canManage --}}
@php
    $team = $depth < 20 ? ($children[$node->id] ?? collect()) : collect();
@endphp

<li class="relative">
    @if ($team->isNotEmpty())
        <details open class="group">
            <summary class="flex cursor-pointer list-none items-center gap-2 [&::-webkit-details-marker]:hidden">
                @include('employees._org-card', ['person' => $node, 'teamSize' => $team->count()])
            </summary>
            <ul class="ms-5 mt-2 space-y-2 border-s-2 border-gray-200 ps-5">
                @foreach ($team as $child)
                    @include('employees._org-node', ['node' => $child, 'depth' => $depth + 1])
                @endforeach
            </ul>
        </details>
    @else
        @include('employees._org-card', ['person' => $node, 'teamSize' => 0])
    @endif
</li>
