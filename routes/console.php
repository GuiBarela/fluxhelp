<?php

use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Support\Brand;
use App\Support\Health;
use App\Support\Subscription;
use Illuminate\Foundation\Inspiring;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Cria (ou promove) o primeiro superadministrador — use em produção no lugar do seeder.
// Sem opções, pergunta nome, e-mail e senha. Com --link (usado por scripts/novo-cliente.sh),
// não pede senha: mostra um link para a própria pessoa criar a senha (vale o prazo de
// auth.passwords.users.expire). Quem já existe só é promovido e mantém a senha.
Artisan::command('helpdesk:admin {--nome= : Nome do administrador} {--email= : E-mail de login} {--link : Gera um link para criar a senha em vez de perguntar}', function () {
    $emailError = fn ($v) => Validator::make(['e' => $v], ['e' => 'required|email'])->fails() ? 'E-mail inválido.' : null;

    $name = trim((string) ($this->option('nome') ?: text('Nome', required: true)));
    $email = trim((string) ($this->option('email') ?: text('E-mail', required: true, validate: $emailError)));

    if ($name === '' || $emailError($email)) {
        $this->error('Informe um nome e um e-mail válido.');

        return 1;
    }

    $existing = User::where('email', $email)->first();

    if ($this->option('link')) {
        $user = $existing ?? new User(['password' => Str::password(40)]);
    } else {
        $user = $existing ?? new User;
        $user->password = password('Senha (mín. 8 caracteres)', required: true, validate: fn ($v) => strlen($v) < 8 ? 'Mínimo de 8 caracteres.' : null);
    }

    $user->forceFill(['name' => $name, 'email' => $email, 'role' => Role::SuperAdmin, 'active' => true])->save();

    $this->info("Superadministrador {$user->email} pronto.");

    if ($this->option('link')) {
        $url = route('password.reset', ['token' => Password::broker()->createToken($user), 'email' => $user->email]);
        $hours = intdiv((int) config('auth.passwords.users.expire'), 60);

        $this->line("Link para criar a senha (vale {$hours} h): {$url}");
    }

    return 0;
})->purpose('Cria ou promove um usuário superadministrador');

// Muda só o perfil de uma conta (não mexe em senha): usuario, admin ou superadmin.
Artisan::command('usuarios:perfil {email} {perfil}', function (string $email, string $perfil) {
    $role = Role::tryFrom($perfil);
    $user = User::where('email', $email)->first();
    if (! $role || ! $user) {
        $this->error(! $role ? 'Perfil inválido. Use: usuario, admin ou superadmin.' : "Nenhuma conta com o e-mail {$email}.");

        return 1;
    }
    $user->update(['role' => $role]);
    $this->info("{$user->name}: agora é {$role->label()}.");

    return 0;
})->purpose('Muda o perfil de uma conta (usuario, admin, superadmin)');

// Define a marca da instalação pela linha de comando (a mesma da tela Gestão → Marca).
Artisan::command('helpdesk:marca {--produto= : Nome do sistema} {--empresa= : Nome da empresa cliente} {--cor= : Cor principal (#rrggbb)} {--credito= : Link "Feito com Fluxhelp": sim ou nao}', function () {
    $values = array_filter([
        'marca.produto' => $this->option('produto'),
        'marca.empresa' => $this->option('empresa'),
        'marca.cor' => $this->option('cor') ? strtolower((string) $this->option('cor')) : null,
    ], fn ($value) => filled($value));

    $credit = $this->option('credito');
    if ($credit !== null) {
        $credit = Str::lower(Str::ascii(trim((string) $credit)));
        if (! in_array($credit, ['sim', 'nao'], true)) {
            $this->error('Use --credito=sim ou --credito=nao.');

            return 1;
        }
    }

    if (isset($values['marca.cor']) && ! Brand::isHexColor($values['marca.cor'])) {
        $this->error('Informe a cor no formato #RRGGBB (ex.: #4f46e5).');

        return 1;
    }

    if ($values === [] && $credit === null) {
        $this->error('Nada a alterar: use --produto, --empresa, --cor e/ou --credito.');

        return 1;
    }

    $values = array_map(fn ($value) => trim((string) $value), $values);
    if ($credit !== null) {
        $values['marca.credito'] = $credit === 'sim';
    }

    Setting::putMany($values);
    $this->info('Marca atualizada: '.Brand::name().(Brand::company() ? ' · '.Brand::company() : '').' ('.Brand::color().').'
        .' Link "Feito com": '.(Brand::showsCredit() ? 'aparece' : 'escondido').'.');

    return 0;
})->purpose('Define nome do sistema, empresa, cor da marca e o link "Feito com"');

// Assinatura do cliente, definida pelo painel central de cobrança (veja o README).
Artisan::command('helpdesk:assinatura
    {--situacao= : ativa, teste, pendente, leitura ou bloqueada}
    {--plano= : Nome do plano (ex.: Essencial)}
    {--tecnicos= : Limite de técnicos; 0 = sem limite}
    {--teste-ate= : Fim do teste grátis (AAAA-MM-DD)}
    {--vencimento= : Vencimento da cobrança em aberto (AAAA-MM-DD); "nenhum" limpa}
    {--link-pagamento= : Link da fatura (https://...); "nenhum" limpa}', function () {
    $values = [];
    $fail = function (string $message): int {
        $this->error($message);

        return 1;
    };
    $date = fn (string $value): ?string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) ? $value : null;

    if (($status = $this->option('situacao')) !== null) {
        $status = SubscriptionStatus::tryFrom(Str::lower(trim($status)));
        if (! $status) {
            return $fail('Situação inválida. Use: '.implode(', ', array_column(SubscriptionStatus::cases(), 'value')).'.');
        }
        $values[Subscription::STATUS_KEY] = $status->value;
    }
    if (($plan = $this->option('plano')) !== null) {
        $values[Subscription::PLAN_KEY] = trim($plan) ?: null;
    }
    if (($limit = $this->option('tecnicos')) !== null) {
        if (! ctype_digit(trim($limit))) {
            return $fail('--tecnicos precisa ser um número inteiro (0 = sem limite).');
        }
        $values[Subscription::LIMIT_KEY] = (int) $limit ?: null;
    }
    foreach (['teste-ate' => Subscription::TRIAL_ENDS_KEY, 'vencimento' => Subscription::DUE_DATE_KEY] as $option => $key) {
        if (($value = $this->option($option)) !== null) {
            if (trim($value) === 'nenhum') {
                $values[$key] = null;
            } elseif (! ($values[$key] = $date(trim($value)))) {
                return $fail("--{$option} precisa ser uma data AAAA-MM-DD (ou \"nenhum\").");
            }
        }
    }
    if (($url = $this->option('link-pagamento')) !== null) {
        $url = trim($url);
        if ($url !== 'nenhum' && ! (str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL))) {
            return $fail('--link-pagamento precisa começar com https:// (ou ser "nenhum").');
        }
        $values[Subscription::PAYMENT_URL_KEY] = $url === 'nenhum' ? null : $url;
    }

    if ($values !== []) {
        Setting::putMany($values);
    }

    $limit = Subscription::technicianLimit();
    $this->info('Assinatura: '.Subscription::status()->label()
        .(Subscription::plan() ? ' · plano '.Subscription::plan() : '')
        .' · técnicos '.Subscription::technicianCount().($limit ? " de {$limit}" : ' (sem limite)')
        .(Subscription::trialEndsAt() ? ' · teste até '.Subscription::trialEndsAt()->format('d/m/Y') : '')
        .(Subscription::dueDate() ? ' · vencida em '.Subscription::dueDate()->format('d/m/Y') : '')
        .(Subscription::paymentUrl() ? ' · com link de pagamento' : '').'.');

    return 0;
})->purpose('Mostra ou define a situação da assinatura, o plano e o limite de técnicos');

// Lê a caixa de chamados a cada minuto (só faz algo se HELPDESK_INBOUND_ENABLED=true).
// Para o agendador rodar, deixe "php artisan schedule:work" ligado (veja o README).
// Envia os e-mails que estão na fila (ex.: boas-vindas dos usuários importados).
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping(5);

// Em somente leitura ou bloqueada, nada novo entra: respostas por e-mail ficam na caixa até liberar.
Schedule::command('chamados:ler-emails')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->when(fn () => config('helpdesk.inbound.enabled') && Subscription::allowsChanges());

// Todo dia às 8h: avisa a TI de domínios, certificados e garantias perto de vencer.
Schedule::command('inventario:alertas-vencimento')->dailyAt('08:00');

// Todo dia às 8h05: vencimentos da empresa (aluguel, seguro, alvará...) para o responsável e a gestão.
Schedule::command('empresa:alertas-vencimento')->dailyAt('08:05');

// Compras paradas: dias úteis às 8h15 lembra cada diretor do que espera a decisão dele há 2+ dias;
// segunda às 8h20, resumo para Compras (paradas/entregas atrasadas) e para quem precisa ajustar.
Schedule::command('compras:lembretes')->weekdays()->at('08:15');
Schedule::command('compras:lembretes --semanal')->mondays()->at('08:20');

// Segunda às 8h: resumo da semana para cada gestor (pendências do setor) e para a diretoria (empresa).
Schedule::command('gestao:resumo-semanal')->mondays()->at('08:00');

// Todo dia às 8h20: seguro, licenciamento e revisões da frota perto de vencer.
Schedule::command('frota:alertas')->dailyAt('08:20');

// Reuniões: lembra o responsável das tarefas que vencem amanhã, hoje e (toda segunda) das atrasadas.
Schedule::command('reunioes:lembretes')->weekdays()->at('08:25');

// Avisos de prazo, escalonamento de atrasos e fechamento automático de resolvidos.
Schedule::command('chamados:automacoes')->everyFiveMinutes()->withoutOverlapping(10)
    ->when(fn () => Subscription::allowsChanges());

// Chamados recorrentes (ex.: conferir backup toda segunda às 8h).
Schedule::command('chamados:recorrentes')->everyFiveMinutes()->withoutOverlapping(10)
    ->when(fn () => Subscription::allowsChanges());

// Monitoramento: testa servidores e serviços a cada minuto (abre incidente e aviso quando algo cai).
Schedule::command('monitor:verificar')->everyMinute()->withoutOverlapping(5);

// Revisão de acessos: no 1º dia de cada trimestre, cada gestor confirma quem do setor ainda deve ter acesso.
Schedule::command('acessos:revisao')->quarterlyOn(1, '08:00');

// Limpeza diária: auditoria com mais de 1 ano e notificações do sininho já lidas há mais de 90 dias.
Schedule::command('model:prune', ['--model' => [AuditLog::class]])->dailyAt('03:00');
Schedule::call(fn () => DatabaseNotification::whereNotNull('read_at')->where('read_at', '<', now()->subDays(90))->delete())
    ->dailyAt('03:10')->name('limpar-notificacoes-lidas');

// Todo dia 1º às 8h: relatório do mês anterior por e-mail para quem tem "Relatório de atendimento".
Schedule::command('relatorio:mensal')->monthlyOn(1, '08:00');

// Todo dia 1º às 8h10: relatório da diretoria do mês anterior (PDF anexo) para quem tem "Painel da diretoria".
Schedule::command('diretoria:relatorio-mensal')->monthlyOn(1, '08:10');

// "Estou vivo" do agendador: o painel:saude avisa se este arquivo parar de ser atualizado.
Schedule::call(fn () => touch(config('helpdesk.health.heartbeat_file')))
    ->everyMinute()
    ->name('agendador-ativo');

// Todo dia às 8h: confere agendador, fila, backup, log e disco; avisa os administradores se algo parou.
// (Também roda logo após o backup noturno, pela tarefa do Windows, para pegar o agendador parado.)
Schedule::command('painel:saude')->dailyAt('08:00');

// Batimento do agendador, conferido pela rota /saude (monitor de disponibilidade).
Schedule::call(fn () => Health::recordHeartbeat())->everyMinute()->name('saude:batimento');
