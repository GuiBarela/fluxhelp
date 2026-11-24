<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Contract;
use App\Models\Domain;
use App\Models\ItService;
use App\Models\Server;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Mapa de serviços: o que as pessoas usam e do que cada serviço depende.
 */
class ItServiceController extends Controller
{
    public function index(): View
    {
        $services = ItService::with(['monitors', 'components', 'owner'])->orderBy('name')->get();

        return view('services.index', [
            'services' => $services->map(fn (ItService $s) => ['service' => $s, 'status' => $s->status()]),
        ]);
    }

    public function create(): View
    {
        return $this->form(new ItService);
    }

    public function store(Request $request): RedirectResponse
    {
        $service = DB::transaction(function () use ($request) {
            $service = ItService::create($this->validated($request));
            $this->syncComponents($request, $service);

            return $service;
        });

        return redirect()->route('services.show', $service)->with('status', 'Serviço cadastrado.');
    }

    public function show(ItService $service): View
    {
        $service->load(['owner', 'components', 'monitors.ticket']);

        return view('services.show', [
            'service' => $service,
            'status' => $service->status(),
            'components' => $service->componentModels(),
            'dependents' => $service->dependents(),
            'changes' => $service->changes()->pending()->orderBy('scheduled_start')->get(),
        ]);
    }

    public function edit(ItService $service): View
    {
        $service->load('components');

        return $this->form($service);
    }

    public function update(Request $request, ItService $service): RedirectResponse
    {
        DB::transaction(function () use ($request, $service) {
            $service->update($this->validated($request, $service));
            $this->syncComponents($request, $service);
        });

        return redirect()->route('services.show', $service)->with('status', 'Serviço atualizado.');
    }

    public function destroy(ItService $service): RedirectResponse
    {
        $service->delete();

        return redirect()->route('services.index')->with('status', "Serviço {$service->name} excluído.");
    }

    private function form(ItService $service): View
    {
        return view('services.form', [
            'service' => $service,
            'staff' => User::staff()->orderBy('name')->get(['id', 'name']),
            'options' => [
                'servidor' => Server::orderBy('hostname')->get()->mapWithKeys(fn ($s) => [$s->id => $s->hostname.($s->ip_address ? " ({$s->ip_address})" : '')]),
                'dominio' => Domain::orderBy('name')->pluck('name', 'id'),
                'ativo' => Asset::where('status', '!=', 'baixado')->orderBy('tag')->get()->mapWithKeys(fn ($a) => [$a->id => $a->label()]),
                'contrato' => Contract::orderBy('name')->get()->mapWithKeys(fn ($c) => [$c->id => $c->name.($c->supplier ? " — {$c->supplier}" : '')]),
                'servico' => ItService::whereKeyNot($service->id ?? 0)->orderBy('name')->pluck('name', 'id'),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?ItService $service = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('it_services')->ignore($service)],
            'description' => ['nullable', 'string', 'max:5000'],
            'criticality' => ['required', Rule::in(array_keys(ItService::CRITICALITIES))],
            'owner_id' => ['nullable', Rule::in(User::staff()->pluck('id')->all())],
            'components' => ['nullable', 'array'],
            'components.*' => ['array'],
            'components.*.*' => ['integer'],
        ]);
    }

    /** Troca as dependências pelas marcadas no formulário (ignora tipos e IDs que não existem). */
    private function syncComponents(Request $request, ItService $service): void
    {
        $service->components()->delete();

        foreach (ItService::COMPONENT_TYPES as $type => [$class]) {
            $ids = array_map('intval', (array) $request->input("components.{$type}", []));
            if ($type === 'servico') {
                $ids = array_diff($ids, [$service->id]); // não depende de si mesmo
            }

            foreach ($class::query()->whereKey($ids)->pluck('id') as $id) {
                $service->components()->create(['component_type' => $type, 'component_id' => $id]);
            }
        }

        $service->unsetRelation('components');
    }
}
