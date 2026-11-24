{{-- E-mail de chamado (markdown do Laravel). Não indente as linhas: indentação vira bloco de código no markdown. --}}
<x-mail::message>
@if ($acceptsReplies)
<div class="reply-marker">{{ $marker }}</div>

@endif
# {{ $title }}

Olá, {{ $name }}!

@if ($intro)
{{ $intro }}

@endif
@if ($messageHtml)
<x-mail::panel>
@if ($messageAuthor)
<div class="message-author">{{ $messageAuthor }} escreveu:</div>
@endif
<div class="message-body">{!! $messageHtml !!}</div>
</x-mail::panel>

@endif
<x-mail::table>
| | |
|:--|:--|
| **Chamado** | {{ $ticket->number }} — {{ $ticket->title }} |
| **Status** | {{ $ticket->status->label() }} |
| **Prioridade** | {{ $ticket->priority->label() }} |
@if ($ticket->category)
| **Categoria** | {{ $ticket->category->name }} |
@endif
@if ($ticket->assignee)
| **Responsável** | {{ $ticket->assignee->name }} |
@endif
@if ($ticket->due_at && $ticket->status->isActive())
| **Previsão de atendimento** | até {{ $ticket->due_at->format('d/m/Y \à\s H:i') }} |
@endif
</x-mail::table>

@if (! empty($rateUrls))
<div class="rating">
<p class="rating-title">{{ $kind === 'resolvido' ? 'Resolveu? Confirme com uma nota para o atendimento:' : 'Como foi o atendimento?' }}</p>
<p class="rating-stars">@foreach ($rateUrls as $stars => $rateUrl)<a href="{{ $rateUrl }}" class="rating-star" title="{{ $stars }} de 5">{{ str_repeat('★', $stars) }}</a>@if (! $loop->last) &nbsp; @endif @endforeach</p>
<p class="rating-help">1 estrela = ruim · 5 estrelas = excelente</p>
</div>

@endif
<x-mail::button :url="$url" color="primary">
{{ $kind === 'resolvido' ? 'Confirmar solução no painel' : 'Ver chamado no painel' }}
</x-mail::button>

@if ($outro)
{{ $outro }}

@endif
@if ($acceptsReplies)
<small>💬 Para responder, basta **responder este e-mail**: sua mensagem e os anexos entram no chamado automaticamente.</small>
@else
<small>Este e-mail é automático e não recebe respostas. Use o botão acima para responder pelo painel.</small>
@endif
</x-mail::message>
