<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\MailSettings;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Datas "há 2 horas", "em 3 dias"... em português.
        Carbon::setLocale(config('app.locale'));

        // URLs em português nas rotas "resource": /ativos/novo, /ativos/1/editar
        Route::resourceVerbs(['create' => 'novo', 'edit' => 'editar']);

        // Uma "porta" por rotina liberável no setor (Admin → Setores). O nome é a chave da permissão:
        // nas rotas ->middleware('can:infraestrutura'), nas views @can('inventario').
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user) => $user->hasPermission($permission));
        }

        $this->registerSearchMacros();

        // Envio e respostas por e-mail configurados em Gestão → E-mail; remetente com o nome da marca.
        MailSettings::apply();

        $this->registerAuthAudit();
    }

    /** Auditoria de acesso: entradas, saídas, tentativas com erro e senhas redefinidas. */
    private function registerAuthAudit(): void
    {
        Event::listen(Login::class, fn (Login $e) => AuditLog::record('login', 'Usuário', $e->user->getAuthIdentifier(), $e->user->email, actor: $e->user));
        Event::listen(Logout::class, fn (Logout $e) => $e->user && AuditLog::record('logout', 'Usuário', $e->user->getAuthIdentifier(), $e->user->email, actor: $e->user));
        Event::listen(PasswordReset::class, fn (PasswordReset $e) => AuditLog::record('senha_redefinida', 'Usuário', $e->user->getAuthIdentifier(), $e->user->email, actor: $e->user));
        // Tentativa com erro: guarda só o e-mail digitado (nunca a senha).
        Event::listen(Failed::class, fn (Failed $e) => AuditLog::record('login_falhou', 'Usuário', $e->user?->getAuthIdentifier(), mb_substr((string) ($e->credentials['email'] ?? ''), 0, 150)));
    }

    /**
     * Busca "contém" para as caixas de pesquisa: ->whereContains('name', $termo).
     * Escapa % e _ para que sejam procurados literalmente (em vez de virarem curingas).
     * O caractere de escape é "!" porque funciona igual no MySQL e no SQLite dos testes.
     */
    private function registerSearchMacros(): void
    {
        $contains = function (string $column, mixed $term, string $boolean = 'and'): Builder {
            /** @var Builder $this */
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], is_scalar($term) ? (string) $term : '');

            return $this->whereRaw($this->getGrammar()->wrap($column)." like ? escape '!'", ["%{$escaped}%"], $boolean);
        };

        Builder::macro('whereContains', $contains);
        Builder::macro('orWhereContains', fn (string $column, mixed $term): Builder => $this->whereContains($column, $term, 'or'));
    }
}
