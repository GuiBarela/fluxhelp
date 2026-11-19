{{-- Link "Feito com Fluxdesk" de volta para o site de vendas (some com: php artisan helpdesk:marca --credito=nao) --}}
@if (\App\Support\Brand::showsCredit())
    <a href="{{ config('helpdesk.credit.url') }}?utm_source=sistema&amp;utm_medium=rodape" target="_blank" rel="noopener"
       {{ $attributes->merge(['class' => 'hover:text-gray-600 hover:underline']) }}>Feito com {{ config('helpdesk.credit.name') }}</a>
@endif
