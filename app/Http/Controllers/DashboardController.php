<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\TicketStatus;
use App\Models\ActionItem;
use App\Models\Announcement;
use App\Models\Policy;
use App\Models\Ticket;
use App\Support\TicketTrends;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $base = fn () => Ticket::query()->visibleTo($user);

        if ($user->isStaff()) {
            $cards = [
                ['label' => 'Abertos', 'value' => $base()->where('status', TicketStatus::Aberto)->count(), 'color' => 'text-blue-600', 'filter' => ['status' => 'aberto']],
                ['label' => 'Em andamento', 'value' => $base()->where('status', TicketStatus::EmAndamento)->count(), 'color' => 'text-amber-600', 'filter' => ['status' => 'em_andamento']],
                ['label' => 'Sem responsável', 'value' => $base()->active()->whereNull('assignee_id')->count(), 'color' => 'text-gray-800', 'filter' => ['assignee' => 'nenhum']],
                ['label' => 'Atrasados', 'value' => $base()->overdue()->count(), 'color' => 'text-red-600', 'filter' => ['status' => 'atrasados']],
                ['label' => 'Resolvidos no mês', 'value' => $base()->where('resolved_at', '>=', now()->startOfMonth())->count(), 'color' => 'text-green-600', 'filter' => ['status' => 'resolvido']],
            ];

            $lists = [
                'Atribuídos a mim' => $base()->active()->where('assignee_id', $user->id)
                    ->with(['requester', 'category'])->orderBy('due_at')->limit(8)->get(),
                'Fila sem responsável' => $base()->active()->whereNull('assignee_id')
                    ->with(['requester', 'category'])->orderBy('due_at')->limit(8)->get(),
            ];
        } else {
            $cards = [
                ['label' => 'Em aberto', 'value' => $base()->active()->count(), 'color' => 'text-blue-600', 'filter' => ['status' => 'ativos']],
                ['label' => 'Aguardando você', 'value' => $base()->where('status', TicketStatus::AguardandoUsuario)->count(), 'color' => 'text-purple-600', 'filter' => ['status' => 'aguardando_usuario']],
                ['label' => 'Resolvidos', 'value' => $base()->where('status', TicketStatus::Resolvido)->count(), 'color' => 'text-green-600', 'filter' => ['status' => 'resolvido']],
            ];

            $lists = [
                'Meus chamados recentes' => $base()->with(['assignee', 'category'])->latest('updated_at')->limit(10)->get(),
            ];
        }

        // Gestão: tendência dos últimos 6 meses (detalhes no Relatório de atendimento).
        $trends = Gate::allows(Permission::Reports->value) ? TicketTrends::monthly(6) : null;

        // Comunicados que pedem confirmação e as tarefas de reunião da pessoa.
        $announcements = Announcement::unreadBy($user)->latest('published_at')->limit(3)->get(['id', 'title', 'body', 'published_at']);
        $myTasks = ActionItem::pending()->where('responsible_id', $user->id)->with('meeting:id,title')
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')->orderBy('due_date')->limit(5)->get();

        $pendingPolicies = Policy::pendingFor($user)->with('currentVersion:id,policy_id,number')->orderBy('title')->limit(3)->get(['id', 'title', 'summary']);

        return view('dashboard', compact('cards', 'lists', 'trends', 'announcements', 'myTasks', 'pendingPolicies'));
    }
}
