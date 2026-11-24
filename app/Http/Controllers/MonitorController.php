<?php

namespace App\Http\Controllers;

use App\Models\ItService;
use App\Models\Monitor;
use App\Models\Server;
use App\Services\MonitorChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Cadastro dos monitores (ping, porta, site) e o botão "testar agora". */
class MonitorController extends Controller
{
    public function index(): View
    {
        return view('monitors.index', [
            'monitors' => Monitor::with(['service', 'server', 'ticket'])
                ->orderByRaw("CASE status WHEN 'fora' THEN 0 WHEN 'desconhecido' THEN 1 ELSE 2 END")
                ->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $server = Server::find($request->integer('servidor'));

        return $this->form(new Monitor([
            'type' => 'ping',
            'server_id' => $server?->id,
            'name' => $server?->hostname,
            'target' => $server?->ip_address ?: $server?->hostname,
            'it_service_id' => ItService::find($request->integer('servico'))?->id,
        ]));
    }

    public function store(Request $request, MonitorChecker $checker): RedirectResponse
    {
        $monitor = Monitor::create($this->validated($request) + ['created_by' => $request->user()->id]);
        $checker->check($monitor); // primeiro teste na hora

        return redirect()->route('monitors.index')->with('status', "Monitor criado. Primeiro teste: {$monitor->fresh()->statusLabel()}".($monitor->last_error ? " ({$monitor->last_error})" : '').'.');
    }

    public function edit(Monitor $monitor): View
    {
        return $this->form($monitor);
    }

    public function update(Request $request, Monitor $monitor): RedirectResponse
    {
        $monitor->update($this->validated($request));

        return redirect()->route('monitors.index')->with('status', 'Monitor atualizado.');
    }

    public function destroy(Monitor $monitor): RedirectResponse
    {
        $monitor->notice?->update(['resolved_at' => now()]);
        $monitor->delete();

        return redirect()->route('monitors.index')->with('status', 'Monitor excluído.');
    }

    /** Testa agora (mesma regra do agendador). */
    public function test(Monitor $monitor, MonitorChecker $checker): RedirectResponse
    {
        $checker->check($monitor);
        $monitor->refresh();

        return back()->with($monitor->last_error ? 'error' : 'status', $monitor->last_error
            ? "{$monitor->name}: falhou ({$monitor->last_error}). Falhas seguidas: {$monitor->failures} de ".Monitor::DOWN_AFTER.' para considerar fora do ar.'
            : "{$monitor->name}: respondeu em ".($monitor->latency_ms === 0 ? 'menos de 1' : $monitor->latency_ms).' ms.');
    }

    private function form(Monitor $monitor): View
    {
        return view('monitors.form', [
            'monitor' => $monitor,
            'services' => ItService::orderBy('name')->get(['id', 'name']),
            'servers' => Server::orderBy('hostname')->get(['id', 'hostname', 'ip_address']),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $host = 'regex:/^[A-Za-z0-9]([A-Za-z0-9.\-]{0,251}[A-Za-z0-9])?$|^\[?[0-9A-Fa-f:]+\]?$/';

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in(array_keys(Monitor::TYPES))],
            'target' => ['required', 'string', 'max:255', $request->input('type') === 'site' ? 'url:http,https' : $host],
            'port' => ['required_if:type,porta', 'nullable', 'integer', 'between:1,65535'],
            'it_service_id' => ['nullable', 'exists:it_services,id'],
            'server_id' => ['nullable', 'exists:servers,id'],
        ], [
            'target.regex' => 'Informe só o nome ou o IP (ex.: 10.0.0.217 ou servidor01), sem espaços ou "http://".',
            'target.url' => 'Informe o endereço completo, começando com http:// ou https://.',
            'port.required_if' => 'Informe a porta (ex.: 443, 3389, 993).',
        ]);

        return $data + [
            'active' => $request->boolean('active'),
            'publish_notice' => $request->boolean('publish_notice'),
            'port' => $data['type'] === 'porta' ? $data['port'] : null,
        ];
    }
}
