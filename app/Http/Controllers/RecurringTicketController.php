<?php

namespace App\Http\Controllers;

use App\Enums\TicketPriority;
use App\Models\Category;
use App\Models\RecurringTicket;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Chamados recorrentes (TI → Chamados recorrentes): tarefas que se repetem,
 * como conferir backup ou trocar senha do Wi-Fi de visitantes.
 */
class RecurringTicketController extends Controller
{
    public function index(): View
    {
        return view('recurring-tickets.index', [
            'recurring' => RecurringTicket::with(['category', 'assignee', 'requester'])->withCount('tickets')
                ->orderByDesc('active')->orderBy('next_run_at')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form(new RecurringTicket(['requester_id' => $request->user()->id, 'frequency' => 'semanal', 'weekday' => 1]));
    }

    public function store(Request $request): RedirectResponse
    {
        $recurring = RecurringTicket::create($this->validated($request) + ['created_by' => $request->user()->id]);

        return redirect()->route('recurring-tickets.index')
            ->with('status', "Recorrência criada. Próximo chamado: {$recurring->next_run_at?->format('d/m/Y H:i')}.");
    }

    public function edit(RecurringTicket $recurringTicket): View
    {
        return $this->form($recurringTicket);
    }

    public function update(Request $request, RecurringTicket $recurringTicket): RedirectResponse
    {
        $recurringTicket->update($this->validated($request));

        return redirect()->route('recurring-tickets.index')->with('status', 'Recorrência atualizada.');
    }

    /** Os chamados já abertos continuam existindo; só param de ser gerados novos. */
    public function destroy(RecurringTicket $recurringTicket): RedirectResponse
    {
        $recurringTicket->delete();

        return redirect()->route('recurring-tickets.index')->with('status', "Recorrência “{$recurringTicket->title}” excluída.");
    }

    private function form(RecurringTicket $recurring): View
    {
        return view('recurring-tickets.form', [
            'recurring' => $recurring,
            'categories' => Category::active()->orderBy('name')->get(['id', 'name']),
            'people' => User::where('active', true)->orderBy('name')->get(['id', 'name']),
            'staff' => User::staff()->where('active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:10000'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'priority' => ['required', Rule::enum(TicketPriority::class)],
            'requester_id' => ['required', Rule::exists('users', 'id')->where('active', true)],
            'assignee_id' => ['nullable', Rule::in(User::staff()->where('active', true)->pluck('id')->all())],
            'frequency' => ['required', Rule::in(array_keys(RecurringTicket::FREQUENCIES))],
            'weekday' => ['nullable', 'required_if:frequency,semanal', 'integer', 'between:0,6'],
            'day_of_month' => ['nullable', 'required_if:frequency,mensal', 'integer', 'between:1,31'],
            'time' => ['required', 'date_format:H:i'],
        ], [
            'weekday.required_if' => 'Escolha o dia da semana.',
            'day_of_month.required_if' => 'Informe o dia do mês.',
            'assignee_id.in' => 'O responsável precisa ser da equipe de atendimento.',
        ], ['title' => 'título', 'description' => 'descrição', 'requester_id' => 'solicitante', 'time' => 'horário']);

        // Só guarda o campo que vale para a frequência escolhida.
        $data['weekday'] = $data['frequency'] === 'semanal' ? (int) $data['weekday'] : null;
        $data['day_of_month'] = $data['frequency'] === 'mensal' ? (int) $data['day_of_month'] : null;
        $data['business_days_only'] = $request->boolean('business_days_only');
        $data['active'] = $request->boolean('active');

        return $data;
    }
}
