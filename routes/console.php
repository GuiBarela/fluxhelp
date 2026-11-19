<?php

use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Brand;
use App\Support\Health;
use Illuminate\Foundation\Inspiring;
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

// Cria (ou promove) o primeiro administrador — use em produção no lugar do seeder.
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

    $user->forceFill(['name' => $name, 'email' => $email, 'role' => Role::Admin, 'active' => true])->save();

    $this->info("Administrador {$user->email} pronto.");

    if ($this->option('link')) {
        $url = route('password.reset', ['token' => Password::broker()->createToken($user), 'email' => $user->email]);
        $hours = intdiv((int) config('auth.passwords.users.expire'), 60);

        $this->line("Link para criar a senha (vale {$hours} h): {$url}");
    }

    return 0;
})->purpose('Cria ou promove um usuário administrador');

// Define a marca da instalação pela linha de comando (a mesma da tela Gestão → Marca).
Artisan::command('helpdesk:marca {--produto= : Nome do sistema} {--empresa= : Nome da empresa cliente} {--cor= : Cor principal (#rrggbb)} {--credito= : Link "Feito com Fluxdesk": sim ou nao}', function () {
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

// Lê a caixa de chamados a cada minuto (só faz algo se HELPDESK_INBOUND_ENABLED=true).
// Para o agendador rodar, deixe "php artisan schedule:work" ligado (veja o README).
// Envia os e-mails que estão na fila (ex.: boas-vindas dos usuários importados).
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::command('chamados:ler-emails')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->when(fn () => config('helpdesk.inbound.enabled'));

// Todo dia às 8h: avisa a TI de domínios, certificados e garantias perto de vencer.
Schedule::command('inventario:alertas-vencimento')->dailyAt('08:00');

// Avisos de prazo, escalonamento de atrasos e fechamento automático de resolvidos.
Schedule::command('chamados:automacoes')->everyFiveMinutes()->withoutOverlapping(10);

// Chamados recorrentes (ex.: conferir backup toda segunda às 8h).
Schedule::command('chamados:recorrentes')->everyFiveMinutes()->withoutOverlapping(10);

// Batimento do agendador, conferido pela rota /saude (monitor de disponibilidade).
Schedule::call(fn () => Health::recordHeartbeat())->everyMinute()->name('saude:batimento');
