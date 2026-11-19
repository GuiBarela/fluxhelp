<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\User;
use App\Support\MailSettings;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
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
