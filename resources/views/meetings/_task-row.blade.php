{{-- Linha de tarefa com os botões de concluir/reabrir. Recebe $task e $showMeeting. --}}
<tr class="align-top" x-data="{ done: false }">
    <td class="px-4 py-3">
        <div @class(['font-medium', 'text-gray-900' => $task->isPending(), 'text-gray-500 line-through' => ! $task->isPending()])>{{ $task->title }}</div>
        @if ($task->details)<div class="mt-0.5 whitespace-pre-line text-xs text-gray-600">{{ $task->details }}</div>@endif
        @if ($showMeeting && $task->meeting)
            <a href="{{ route('meetings.show', $task->meeting) }}" class="text-xs text-gray-500 hover:text-indigo-700">{{ $task->meeting->title }} · {{ $task->meeting->held_at->format('d/m/Y') }}</a>
        @endif
        @if ($task->done_note)<div class="mt-1 text-xs text-gray-600">✓ {{ $task->done_note }}</div>@endif
    </td>
    <td class="px-4 py-3 text-gray-700">{{ $task->responsible?->name ?? '—' }}</td>
    <td class="whitespace-nowrap px-4 py-3">
        <span class="badge {{ $task->badgeClasses() }}">{{ $task->statusLabel() }}</span>
        <div @class(['mt-0.5 text-xs', 'font-medium text-red-600' => $task->isOverdue(), 'text-gray-500' => ! $task->isOverdue()])>{{ $task->dueLabel() ?? 'sem prazo' }}</div>
    </td>
    <td class="whitespace-nowrap px-4 py-3 text-right">
        @if ($task->canBeUpdatedBy(Auth::user()))
            @if ($task->isPending())
                <button type="button" @click="done = ! done" class="btn-secondary px-3 py-1 text-xs">✓ Concluir</button>
                <form x-show="done" x-cloak method="POST" action="{{ route('meetings.tasks.update', $task) }}" class="mt-2 flex flex-col items-end gap-1">
                    @csrf @method('PATCH')
                    <input type="hidden" name="status" value="concluida">
                    <input name="done_note" maxlength="2000" placeholder="Como ficou? (opcional)" class="form-control w-56 py-1 text-xs">
                    <button class="btn-primary px-3 py-1 text-xs">Confirmar</button>
                </form>
            @else
                <form method="POST" action="{{ route('meetings.tasks.update', $task) }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="status" value="pendente">
                    <button class="link text-xs">Reabrir</button>
                </form>
            @endif
        @endif
    </td>
</tr>
