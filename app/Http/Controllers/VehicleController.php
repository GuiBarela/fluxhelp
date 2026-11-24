<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\Employee;
use App\Models\Sector;
use App\Models\Vehicle;
use App\Models\VehicleEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Frota (rotina "frota"; a diretoria consulta). */
class VehicleController extends Controller
{
    private function manages(Request $request): bool
    {
        return $request->user()->hasPermission(Permission::Fleet);
    }

    private function authorizeView(Request $request): void
    {
        abort_unless($this->manages($request) || $request->user()->hasPermission(Permission::Executive), 403);
    }

    public function index(Request $request): View
    {
        $this->authorizeView($request);
        $vehicles = Vehicle::with(['driver:id,name', 'sector:id,name'])
            ->when(! $request->boolean('inativos'), fn ($q) => $q->where('status', '!=', 'inativo'))
            ->orderBy('plate')->get();
        $yearStart = now()->startOfYear()->toDateString();

        return view('vehicles.index', [
            'vehicles' => $vehicles,
            'due' => $vehicles->flatMap(fn (Vehicle $v) => array_map(fn ($i) => $i + ['vehicle' => $v], $v->dueItems()))->sortBy(fn ($i) => $i['days'] ?? -9999)->values(),
            'fines' => VehicleEvent::with(['employee:id,name'])->where('type', 'multa')->whereDate('happened_on', '>=', $yearStart)->get(),
            'costYear' => (float) VehicleEvent::whereDate('happened_on', '>=', $yearStart)->sum('cost'),
            'manages' => $this->manages($request),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($this->manages($request), 403);

        return $this->form(new Vehicle);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        $vehicle = Vehicle::create($this->validated($request));

        return redirect()->route('vehicles.show', $vehicle)->with('status', "Veículo {$vehicle->plate} cadastrado.");
    }

    public function show(Request $request, Vehicle $vehicle): View
    {
        $this->authorizeView($request);

        return view('vehicles.show', [
            'vehicle' => $vehicle->load(['driver:id,name', 'sector:id,name']),
            'events' => $vehicle->events()->with(['user:id,name', 'employee:id,name'])->paginate(30),
            'employees' => Employee::active()->orderBy('name')->get(['id', 'name']),
            'manages' => $this->manages($request),
        ]);
    }

    public function edit(Request $request, Vehicle $vehicle): View
    {
        abort_unless($this->manages($request), 403);

        return $this->form($vehicle);
    }

    public function update(Request $request, Vehicle $vehicle): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        $vehicle->update($this->validated($request, $vehicle));

        return redirect()->route('vehicles.show', $vehicle)->with('status', 'Veículo atualizado.');
    }

    /** Registra km, revisão, abastecimento, multa... e atualiza o veículo quando faz sentido. */
    public function event(Request $request, Vehicle $vehicle): RedirectResponse
    {
        abort_unless($this->manages($request), 403);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(VehicleEvent::TYPES))],
            'happened_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'km' => ['nullable', 'integer', 'min:0', 'max:9999999', Rule::requiredIf($request->input('type') === 'km')],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'employee_id' => ['nullable', 'exists:employees,id', Rule::requiredIf(in_array($request->input('type'), ['motorista'], true))],
            'description' => ['nullable', 'string', 'max:1000'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'next_service_on' => ['nullable', 'date_format:Y-m-d'],
            'next_service_km' => ['nullable', 'integer', 'min:0', 'max:9999999'],
        ], ['employee_id.required' => 'Escolha o motorista.'], ['km' => 'km', 'cost' => 'valor', 'employee_id' => 'motorista', 'happened_on' => 'data']);

        DB::transaction(function () use ($vehicle, $data, $request) {
            $vehicle->events()->create(collect($data)->except(['next_service_on', 'next_service_km'])->all() + ['user_id' => $request->user()->id, 'created_at' => now()]);

            $changes = [];
            if (! empty($data['km']) && $data['km'] > $vehicle->km) {
                $changes['km'] = $data['km'];
            }
            if ($data['type'] === 'motorista') {
                $changes['driver_id'] = $data['employee_id'];
                $changes['status'] = 'em_uso';
            }
            if ($data['type'] === 'revisao') {
                $changes['next_service_on'] = $data['next_service_on'] ?? null;
                $changes['next_service_km'] = $data['next_service_km'] ?? null;
            }
            if ($changes) {
                $vehicle->update($changes);
            }
        });

        return back()->with('status', VehicleEvent::TYPES[$data['type']].' registrado(a).');
    }

    private function form(Vehicle $vehicle): View
    {
        return view('vehicles.form', [
            'vehicle' => $vehicle,
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
            'employees' => Employee::active()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Vehicle $vehicle = null): array
    {
        $request->merge(['plate' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $request->input('plate')))]);

        return $request->validate([
            'plate' => ['required', 'string', 'size:7', Rule::unique('vehicles')->ignore($vehicle)],
            'model' => ['required', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:60'],
            'year' => ['nullable', 'integer', 'between:1980,'.(now()->year + 1)],
            'color' => ['nullable', 'string', 'max:30'],
            'status' => ['required', Rule::in(array_keys(Vehicle::STATUSES))],
            'sector_id' => ['nullable', 'exists:sectors,id'],
            'driver_id' => ['nullable', 'exists:employees,id'],
            'km' => ['required', 'integer', 'min:0', 'max:9999999'],
            'insurance_until' => ['nullable', 'date_format:Y-m-d'],
            'licensing_due' => ['nullable', 'date_format:Y-m-d'],
            'next_service_on' => ['nullable', 'date_format:Y-m-d'],
            'next_service_km' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], ['plate.size' => 'A placa tem 7 caracteres (ex.: ABC1D23).'], ['plate' => 'placa', 'model' => 'modelo']);
    }
}
