<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TicketPriority;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\ServiceItem;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Cadastro do catálogo de serviços (Gestão → Catálogo de serviços).
 */
class ServiceItemController extends Controller
{
    public function index(): View
    {
        return view('admin.service-items.index', [
            'items' => ServiceItem::with(['category', 'approver'])->withCount('tickets')->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new ServiceItem([
            'fields' => [['label' => '', 'type' => 'text', 'required' => true, 'options' => []]],
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        ServiceItem::create($this->validated($request));

        return redirect()->route('admin.service-items.index')->with('status', 'Serviço adicionado ao catálogo.');
    }

    public function edit(ServiceItem $serviceItem): View
    {
        return $this->form($serviceItem);
    }

    public function update(Request $request, ServiceItem $serviceItem): RedirectResponse
    {
        $serviceItem->update($this->validated($request));

        return redirect()->route('admin.service-items.index')->with('status', 'Serviço atualizado.');
    }

    /** Só apaga se nunca foi usado; com histórico, o certo é desativar. */
    public function destroy(ServiceItem $serviceItem): RedirectResponse
    {
        if ($serviceItem->tickets()->exists()) {
            return back()->withErrors(['delete' => "“{$serviceItem->name}” já tem solicitações. Desative em vez de excluir, para manter o histórico."]);
        }

        $serviceItem->delete();

        return redirect()->route('admin.service-items.index')->with('status', 'Serviço excluído.');
    }

    private function form(ServiceItem $item): View
    {
        return view('admin.service-items.form', [
            'item' => $item,
            'categories' => Category::active()->orderBy('name')->get(['id', 'name']),
            'people' => User::where('active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:16'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'priority' => ['required', Rule::enum(TicketPriority::class)],
            'requires_approval' => ['boolean'],
            'approver_mode' => ['required', Rule::in(array_keys(ServiceItem::APPROVER_MODES))],
            'approver_id' => ['nullable', 'required_if:approver_mode,usuario', Rule::exists('users', 'id')->where('active', true)],
            'sort_order' => ['nullable', 'integer', 'between:0,999'],
            'fields' => ['nullable', 'array', 'max:20'],
            'fields.*.label' => ['required', 'string', 'max:100'],
            'fields.*.type' => ['required', Rule::in(array_keys(ServiceItem::FIELD_TYPES))],
            'fields.*.required' => ['nullable', 'boolean'],
            'fields.*.options' => ['nullable', 'string', 'max:1000', 'required_if:fields.*.type,select'],
        ], [
            'approver_id.required_if' => 'Escolha quem vai aprovar.',
            'fields.*.label.required' => 'Dê um nome para cada campo.',
            'fields.*.options.required_if' => 'Liste as opções, uma por linha.',
        ], ['name' => 'nome do serviço']);

        $data['fields'] = array_values(array_map(fn (array $f) => [
            'label' => trim($f['label']),
            'type' => $f['type'],
            'required' => filter_var($f['required'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'options' => $f['type'] === 'select'
                ? array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) ($f['options'] ?? '')))))
                : [],
        ], $data['fields'] ?? []));

        $data['requires_approval'] = $request->boolean('requires_approval');
        $data['active'] = $request->boolean('active');
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['approver_id'] = $data['approver_mode'] === 'usuario' ? $data['approver_id'] : null;

        return $data;
    }
}
