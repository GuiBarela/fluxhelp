<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Sector;
use App\Models\User;
use App\Support\Subscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Setores e o que cada um pode acessar. A tela edita todos de uma vez e grava
 * tudo com um único "Salvar" (nomes, rotinas liberadas, setores novos e exclusões).
 */
class SectorController extends Controller
{
    public function index(): View
    {
        return view('admin.sectors.index', [
            'sectors' => Sector::with('permissions')->withCount(['users', 'employees'])->orderBy('name')->get(),
            'people' => User::where('active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Recebe sectors[chave][campo]. Chave numérica = setor existente; "new_*" = setor novo.
     * sectors[chave][permissions][] = rotinas marcadas; sectors[chave][_delete]=1 = excluir.
     */
    public function save(Request $request): RedirectResponse
    {
        $input = $request->input('sectors', []);
        $existing = Sector::withCount(['users', 'employees'])->get()->keyBy('id');

        $request->validate(...$this->rules($input, $existing));

        $this->guardDeletions($input, $existing);

        $counts = ['criado' => 0, 'atualizado' => 0, 'excluído' => 0];
        $super = $request->user()->isSuperAdmin();

        // Função comum (não "fn"): precisa alterar $counts por referência
        Subscription::guardTechnicians(function () use ($input, $existing, $super, &$counts) {
            DB::transaction(function () use ($input, $existing, $super, &$counts) {
                foreach ($input as $key => $row) {
                    $sector = $this->existing($key, $existing);

                    if ($this->isDeleted($row)) {
                        if ($sector) {
                            $sector->delete();
                            $counts['excluído']++;
                        }

                        continue;
                    }

                    $permissions = array_map(fn ($p) => Permission::from($p), $row['permissions'] ?? []);
                    // Celulares e configurações da TI: só o superadministrador libera ou tira (o administrador mantém como estava).
                    if (! $super) {
                        $permissions = array_values(array_filter($permissions, fn (Permission $p) => ! $p->isSuperAdminOnly()));
                        if ($sector) {
                            array_push($permissions, ...array_filter($sector->permissionList(), fn (Permission $p) => $p->isSuperAdminOnly()));
                        }
                    }
                    $sector ??= new Sector;
                    $before = $sector->exists ? [$sector->name, $sector->description, $sector->manager_id, $sector->purchase_approver_id, $sector->permissions()->pluck('permission')->sort()->values()->all()] : null;

                    $sector->fill([
                        'name' => trim($row['name']),
                        'description' => filled($row['description'] ?? null) ? trim($row['description']) : null,
                        'manager_id' => filled($row['manager_id'] ?? null) ? (int) $row['manager_id'] : null,
                        'purchase_approver_id' => filled($row['purchase_approver_id'] ?? null) ? (int) $row['purchase_approver_id'] : null,
                    ])->save();
                    $sector->syncPermissions($permissions);

                    $after = [$sector->name, $sector->description, $sector->manager_id, $sector->purchase_approver_id, $sector->permissions()->pluck('permission')->sort()->values()->all()];

                    if ($before === null) {
                        $counts['criado']++;
                    } elseif ($before !== $after) {
                        $counts['atualizado']++;
                    }
                }
            });
        }, 'tecnicos');

        $summary = collect($counts)->filter()->map(fn ($n, $label) => "{$n} {$label}".($n > 1 ? 's' : ''))->join(', ');

        return redirect()->route('admin.sectors.index')
            ->with('status', $summary ? "Setores salvos: {$summary}." : 'Nenhuma alteração para salvar.');
    }

    /**
     * @param  array<string, array<string, mixed>>  $input
     * @return array{0: array<string, mixed>, 1: array<string, string>, 2: array<string, string>}
     */
    private function rules(array $input, Collection $existing): array
    {
        $rules = [];
        $attributes = ['sectors.*.permissions.*' => 'rotina'];

        foreach ($input as $key => $row) {
            if ($this->isDeleted($row)) {
                continue;
            }
            $rules["sectors.$key.name"] = ['required', 'string', 'max:100', Rule::unique('sectors', 'name')->ignore($this->existing($key, $existing))];
            $rules["sectors.$key.description"] = ['nullable', 'string', 'max:255'];
            $rules["sectors.$key.manager_id"] = ['nullable', Rule::exists('users', 'id')->where('active', true)];
            $rules["sectors.$key.purchase_approver_id"] = ['nullable', Rule::exists('users', 'id')->where('active', true)];
            $rules["sectors.$key.permissions"] = ['nullable', 'array'];
            $rules["sectors.$key.permissions.*"] = [Rule::enum(Permission::class)];
            $attributes += ["sectors.$key.name" => 'nome do setor', "sectors.$key.description" => 'descrição'];
        }

        // "distinct" compara os setores entre si; precisa vir depois das regras de cada linha.
        $rules['sectors.*.name'] = ['distinct:ignore_case'];

        return [$rules, ['sectors.*.name.distinct' => 'Há dois setores com o mesmo nome.'], $attributes];
    }

    /** Não exclui setor com pessoas: elas perderiam o acesso sem aviso. */
    private function guardDeletions(array $input, Collection $existing): void
    {
        $blocked = [];
        foreach ($input as $key => $row) {
            $sector = $this->existing($key, $existing);
            if ($sector && $this->isDeleted($row) && ($sector->users_count + $sector->employees_count) > 0) {
                $blocked["sectors.$key._delete"] = "O setor {$sector->name} tem {$sector->users_count} usuário(s) e {$sector->employees_count} funcionário(s). Mude essas pessoas de setor antes de excluir.";
            }
        }

        if ($blocked) {
            throw ValidationException::withMessages($blocked);
        }
    }

    private function existing(string|int $key, Collection $existing): ?Sector
    {
        return is_numeric($key) ? $existing->get((int) $key) : null;
    }

    private function isDeleted(array $row): bool
    {
        return filter_var($row['_delete'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }
}
