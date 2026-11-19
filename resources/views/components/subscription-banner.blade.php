{{-- Faixa da assinatura: teste grátis e pagamento pendente (só administradores); somente leitura (todos). --}}
@php
    use App\Enums\SubscriptionStatus;
    use App\Support\Subscription;

    $status = Subscription::status();
    $isAdmin = (bool) auth()->user()?->isAdmin();
    $due = Subscription::dueDate()?->format('d/m/Y');
    $paymentUrl = $isAdmin ? Subscription::paymentUrl() : null;

    $banner = match (true) {
        $status === SubscriptionStatus::Teste && $isAdmin => [
            'sky',
            'Teste grátis'.(Subscription::trialEndsAt() ? ' até '.Subscription::trialEndsAt()->format('d/m/Y') : '').'. Depois disso, a assinatura começa automaticamente.',
        ],
        $status === SubscriptionStatus::Pendente && $isAdmin => [
            'amber',
            'Pagamento pendente'.($due ? " desde {$due}" : '').'. Regularize para evitar que o sistema fique somente leitura e depois suspenso.',
        ],
        $status === SubscriptionStatus::Leitura => [
            'red',
            'Sistema em modo somente leitura por pendência de pagamento'.($due ? " desde {$due}" : '').'. Dá para consultar, mas não criar nem alterar nada.'
                .($isAdmin ? ' Regularize o pagamento para liberar.' : ' Fale com o administrador do sistema.'),
        ],
        default => null,
    };

    $colors = [
        'sky' => 'border-sky-200 bg-sky-50 text-sky-900',
        'amber' => 'border-amber-200 bg-amber-50 text-amber-900',
        'red' => 'border-red-200 bg-red-50 text-red-900',
    ];
@endphp

@if ($banner)
    <div class="border-b {{ $colors[$banner[0]] }}" role="status">
        <div class="max-w-7xl mx-auto flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 text-sm sm:px-6 lg:px-8">
            <span>{{ $banner[1] }}</span>
            @if ($paymentUrl && $status !== SubscriptionStatus::Teste)
                <a href="{{ $paymentUrl }}" target="_blank" rel="noopener" class="btn-primary whitespace-nowrap">Pagar agora</a>
            @endif
        </div>
    </div>
@endif
