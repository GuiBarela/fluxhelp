@props(['ticket', 'attachments'])

@if ($attachments->isNotEmpty())
    <ul {{ $attributes->class('mt-3 flex flex-wrap gap-2') }}>
        @foreach ($attachments as $file)
            <li>
                <a href="{{ route('attachments.download', [$ticket, $file]) }}"
                   class="inline-flex items-center gap-1.5 rounded-md border border-gray-200 bg-gray-50 px-2.5 py-1 text-xs text-gray-700 hover:border-indigo-300 hover:bg-indigo-50">
                    <svg class="h-3.5 w-3.5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                    {{ $file->original_name }}
                    <span class="text-gray-400">({{ $file->humanSize() }})</span>
                </a>
            </li>
        @endforeach
    </ul>
@endif
