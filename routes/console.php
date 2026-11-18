<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Cria (ou promove) o primeiro administrador — use em produção no lugar do seeder.
Artisan::command('helpdesk:admin', function () {
    $name = text('Nome', required: true);
    $email = text('E-mail', required: true, validate: fn ($v) => Validator::make(['e' => $v], ['e' => 'email'])->fails() ? 'E-mail inválido.' : null);
    $pass = password('Senha (mín. 8 caracteres)', required: true, validate: fn ($v) => strlen($v) < 8 ? 'Mínimo de 8 caracteres.' : null);

    $user = User::updateOrCreate(
        ['email' => $email],
        ['name' => $name, 'password' => $pass, 'role' => Role::Admin, 'active' => true],
    );

    $this->info("Administrador {$user->email} pronto.");
})->purpose('Cria ou promove um usuário administrador');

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
