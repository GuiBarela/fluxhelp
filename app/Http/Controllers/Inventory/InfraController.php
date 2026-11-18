<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\Server;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Aba "Servidores e domínios" do inventário: lista os dois e faz o CRUD de cada um.
 */
class InfraController extends Controller
{
    public function index(Request $request): View
    {
        $q = $request->input('q');

        return view('inventory.infra.index', [
            'servers' => Server::query()
                ->when($q, fn ($s) => $s->where(fn ($s) => $s
                    ->whereContains('hostname', $q)
                    ->orWhereContains('ip_address', $q)
                    ->orWhereContains('roles', $q)
                    ->orWhereContains('domain', $q)))
                ->orderBy('hostname')->get(),
            'domains' => Domain::query()
                ->when($q, fn ($d) => $d->whereContains('name', $q))
                ->orderByRaw('expires_at IS NULL')->orderBy('expires_at')->get(),
        ]);
    }

    // ---- Servidores ------------------------------------------------------

    public function createServer(): View
    {
        return view('inventory.infra.server-form', ['server' => new Server(['kind' => 'vm', 'status' => 'online'])]);
    }

    public function storeServer(Request $request): RedirectResponse
    {
        Server::create($this->validateServer($request));

        return redirect()->route('infra.index')->with('status', 'Servidor cadastrado.');
    }

    public function editServer(Server $server): View
    {
        return view('inventory.infra.server-form', compact('server'));
    }

    public function updateServer(Request $request, Server $server): RedirectResponse
    {
        $server->update($this->validateServer($request, $server));

        return redirect()->route('infra.index')->with('status', 'Servidor atualizado.');
    }

    public function destroyServer(Server $server): RedirectResponse
    {
        $server->delete();

        return redirect()->route('infra.index')->with('status', "Servidor {$server->hostname} removido.");
    }

    // ---- Domínios --------------------------------------------------------

    public function createDomain(): View
    {
        return view('inventory.infra.domain-form', ['domain' => new Domain(['kind' => 'externo'])]);
    }

    public function storeDomain(Request $request): RedirectResponse
    {
        Domain::create($this->validateDomain($request));

        return redirect()->route('infra.index')->with('status', 'Domínio cadastrado.');
    }

    public function editDomain(Domain $domain): View
    {
        return view('inventory.infra.domain-form', compact('domain'));
    }

    public function updateDomain(Request $request, Domain $domain): RedirectResponse
    {
        $domain->update($this->validateDomain($request, $domain));

        return redirect()->route('infra.index')->with('status', 'Domínio atualizado.');
    }

    public function destroyDomain(Domain $domain): RedirectResponse
    {
        $domain->delete();

        return redirect()->route('infra.index')->with('status', "Domínio {$domain->name} removido.");
    }

    // ---- Validação -------------------------------------------------------

    private function validateServer(Request $request, ?Server $server = null): array
    {
        return $request->validate([
            'hostname' => ['required', 'string', 'max:255', Rule::unique('servers')->ignore($server)],
            'ip_address' => ['nullable', 'ip'],
            'operating_system' => ['nullable', 'string', 'max:255'],
            'roles' => ['nullable', 'string', 'max:255'],
            'domain' => ['nullable', 'string', 'max:255'],
            'kind' => ['required', Rule::in(array_keys(Server::KINDS))],
            'status' => ['required', Rule::in(array_keys(Server::STATUSES))],
            'location' => ['nullable', 'string', 'max:255'],
            'specs' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    private function validateDomain(Request $request, ?Domain $domain = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9.-]+$/i', Rule::unique('domains')->ignore($domain)],
            'kind' => ['required', Rule::in(array_keys(Domain::KINDS))],
            'registrar' => ['nullable', 'string', 'max:255'],
            'dns_provider' => ['nullable', 'string', 'max:255'],
            'expires_at' => ['nullable', 'date_format:Y-m-d'],
            'ssl_expires_at' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], ['name.regex' => 'Informe só o domínio, sem http:// ou barras (ex.: empresa.com.br).']);
    }
}
