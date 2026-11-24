<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Jobs\SendTeamsMessage;
use App\Models\Category;
use App\Models\Holiday;
use App\Models\Setting;
use App\Models\Ticket;
use App\Services\TeamsNotifier;
use App\Support\Brand;
use App\Support\BrazilianHolidays;
use App\Support\BusinessCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Configurações de atendimento: expediente (para o prazo/SLA), feriados e automações.
 */
class ServiceSettingsController extends Controller
{
    /** Valores padrão quando ainda não foram salvos. */
    public const DEFAULTS = [
        'expediente.ativo' => true,
        'expediente.dias' => [1, 2, 3, 4, 5],
        'expediente.inicio' => '08:00',
        'expediente.fim' => '18:00',
        'automacao.aviso_minutos' => 60,
        'automacao.escalar_atraso' => true,
        'automacao.fechar_apos_dias' => 3,
        'inbound.criar_chamados' => true,
        'inbound.categoria' => null,
        'teams.webhook' => null,
        'teams.urgentes' => true,
        'teams.atrasos' => true,
        'teams.monitor' => true,
    ];

    public function index(): View
    {
        return view('admin.service-settings.index', [
            'settings' => collect(self::DEFAULTS)->map(fn ($default, $key) => Setting::get($key, $default))->all(),
            'holidays' => Holiday::orderBy('date')->whereYear('date', '>=', now()->year - 1)->get(),
            'categories' => Category::active()->orderBy('name')->get(['id', 'name']),
            'inboundAddress' => config('helpdesk.inbound.enabled') ? config('helpdesk.inbound.address') : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'dias' => ['required', 'array', 'min:1'],
            'dias.*' => ['integer', 'between:1,7'],
            'inicio' => ['required', 'date_format:H:i'],
            'fim' => ['required', 'date_format:H:i', 'after:inicio'],
            'aviso_minutos' => ['required', 'integer', 'between:0,1440'],
            'fechar_apos_dias' => ['required', 'integer', 'between:0,60'],
            'teams_webhook' => ['nullable', 'url:https', 'max:2000'],
            'inbound_categoria' => ['nullable', 'exists:categories,id'],
        ], [
            'teams_webhook.url' => 'Cole o endereço completo do webhook do Teams (começa com https://).',
            'dias.required' => 'Marque pelo menos um dia de expediente.',
            'fim.after' => 'O fim do expediente deve ser depois do início.',
        ], [
            'inicio' => 'início do expediente', 'fim' => 'fim do expediente',
            'aviso_minutos' => 'aviso antes do prazo', 'fechar_apos_dias' => 'fechamento automático',
        ]);

        Setting::putMany([
            'expediente.ativo' => $request->boolean('expediente_ativo'),
            'expediente.dias' => array_values(array_unique(array_map('intval', $data['dias']))),
            'expediente.inicio' => $data['inicio'],
            'expediente.fim' => $data['fim'],
            'automacao.aviso_minutos' => (int) $data['aviso_minutos'],
            'automacao.escalar_atraso' => $request->boolean('escalar_atraso'),
            'automacao.fechar_apos_dias' => (int) $data['fechar_apos_dias'],
            'teams.webhook' => $data['teams_webhook'] ?? null,
            'inbound.criar_chamados' => $request->boolean('inbound_criar_chamados'),
            'inbound.categoria' => isset($data['inbound_categoria']) ? (int) $data['inbound_categoria'] : null,
        ] + collect(TeamsNotifier::EVENTS)->mapWithKeys(fn ($label, $key) => [$key => $request->boolean(str_replace('.', '_', $key))])->all());

        $updated = $this->recalculateOpenTickets();

        return back()->with('status', "Configurações salvas. Prazo recalculado em {$updated} chamado(s) em aberto.");
    }

    /** Manda uma mensagem de teste agora (sem fila) para conferir o webhook do Teams. */
    public function testTeams(): RedirectResponse
    {
        $webhook = Setting::get('teams.webhook');
        if (blank($webhook)) {
            return back()->with('error', 'Cole e salve o endereço do webhook do Teams antes de testar.');
        }

        try {
            (new SendTeamsMessage($webhook, '✅ '.Brand::name().' conectado', 'Teste do aviso no Teams: se você está lendo isto, os avisos vão chegar neste canal.', [], route('dashboard'), 'good'))->handle();
        } catch (Throwable $e) {
            return back()->with('error', 'O Teams não aceitou a mensagem: '.Str::limit($e->getMessage(), 200));
        }

        return back()->with('status', 'Mensagem de teste enviada. Confira o canal no Teams.');
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', function (string $attribute, mixed $value, \Closure $fail) {
                if (Holiday::whereDate('date', $value)->exists()) {
                    $fail('Já existe um feriado nesta data.');
                }
            }],
            'name' => ['required', 'string', 'max:100'],
        ], [], ['date' => 'data', 'name' => 'nome do feriado']);

        Holiday::create($data);
        $this->recalculateOpenTickets();

        return back()->with('status', 'Feriado cadastrado.');
    }

    public function destroyHoliday(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();
        $this->recalculateOpenTickets();

        return back()->with('status', "Feriado “{$holiday->name}” removido.");
    }

    /** Cadastra os feriados nacionais do ano (os que já existem são mantidos). */
    public function importNationalHolidays(Request $request): RedirectResponse
    {
        $year = (int) $request->validate(['year' => ['required', 'integer', 'between:2000,2100']])['year'];

        $created = 0;
        foreach (BrazilianHolidays::forYear($year) as $date => $name) {
            // whereDate: compara só o dia (o banco pode guardar a data com horário)
            if (! Holiday::whereDate('date', $date)->exists()) {
                Holiday::create(['date' => $date, 'name' => $name]);
                $created++;
            }
        }
        $this->recalculateOpenTickets();

        return back()->with('status', "{$created} feriado(s) nacional(is) de {$year} cadastrado(s).");
    }

    /** As regras mudaram: refaz o prazo dos chamados ainda em atendimento (não pausados). */
    private function recalculateOpenTickets(): int
    {
        $calendar = BusinessCalendar::current();
        $count = 0;

        Ticket::query()
            ->whereIn('status', TicketStatus::active())
            ->whereNull('sla_paused_at')
            ->each(function (Ticket $ticket) use ($calendar, &$count) {
                $ticket->recalculateDueDate($calendar);
                $ticket->saveQuietly();
                $count++;
            });

        return $count;
    }
}
