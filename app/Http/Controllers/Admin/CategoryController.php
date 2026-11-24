<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Categorias de chamado e a regra de atribuição automática de cada uma.
 * A tela edita todas de uma vez (um único "Salvar").
 */
class CategoryController extends Controller
{
    public function index(): View
    {
        return view('admin.categories.index', [
            'categories' => Category::withCount('tickets')->orderBy('name')->get(),
            'staff' => User::staff()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:categories,name'],
        ]);

        Category::create($data);

        return back()->with('status', 'Categoria criada.');
    }

    /** Salva todas as categorias: nome, ativa e regra de atribuição. Não apaga, para preservar o histórico. */
    public function saveAll(Request $request): RedirectResponse
    {
        $categories = Category::all()->keyBy('id');
        $staffIds = User::staff()->pluck('id')->all();

        $rules = [];
        foreach (array_keys($request->input('categories', [])) as $id) {
            $rules["categories.$id.name"] = ['required', 'string', 'max:100', Rule::unique('categories', 'name')->ignore($id)];
            $rules["categories.$id.assignment_mode"] = ['required', Rule::in(array_keys(Category::ASSIGNMENT_MODES))];
            $rules["categories.$id.default_assignee_id"] = ["required_if:categories.$id.assignment_mode,fixo", 'nullable', Rule::in($staffIds)];
            $rules["categories.$id.sla_hours"] = ['nullable', 'integer', 'min:1', 'max:720'];
        }
        $rules['categories.*.name'] = ['distinct:ignore_case'];

        $data = $request->validate($rules, [
            'categories.*.default_assignee_id.required_if' => 'Escolha o técnico que vai receber os chamados desta categoria.',
            'categories.*.default_assignee_id.in' => 'Escolha alguém da equipe de atendimento.',
            'categories.*.name.distinct' => 'Há duas categorias com o mesmo nome.',
        ], ['categories.*.name' => 'nome da categoria']);

        $changed = 0;
        DB::transaction(function () use ($data, $categories, $request, &$changed) {
            foreach ($data['categories'] ?? [] as $id => $row) {
                $category = $categories->get((int) $id);
                if (! $category) {
                    continue;
                }

                $category->fill([
                    'name' => trim($row['name']),
                    'active' => $request->boolean("categories.$id.active"),
                    'assignment_mode' => $row['assignment_mode'],
                    'default_assignee_id' => $row['assignment_mode'] === 'fixo' ? $row['default_assignee_id'] : null,
                    'sla_hours' => filled($row['sla_hours'] ?? null) ? (int) $row['sla_hours'] : null,
                ]);

                if ($category->isDirty()) {
                    $category->save();
                    $changed++;
                }
            }
        });

        return back()->with('status', $changed ? "{$changed} categoria(s) atualizada(s)." : 'Nenhuma alteração para salvar.');
    }
}
