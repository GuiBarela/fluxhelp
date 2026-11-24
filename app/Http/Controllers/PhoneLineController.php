<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Phone;
use App\Models\PhoneLine;
use App\Models\Sector;
use App\Support\Spreadsheet\SpreadsheetExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Linhas telefônicas (rotina "linhas"): número, operadora, plano, custo, chip e com quem está. */
class PhoneLineController extends Controller
{
    public function index(Request $request): View
    {
        $active = PhoneLine::active();

        return view('phone-lines.index', [
            'lines' => $this->listQuery($request)->paginate(50)->withQueryString(),
            'totals' => [
                'active' => (clone $active)->count(),
                'monthly' => (float) (clone $active)->sum('monthly_cost'),
                'unassigned' => (clone $active)->whereNull('employee_id')->whereNull('sector_id')->count(),
                'byCarrier' => (clone $active)->selectRaw("COALESCE(NULLIF(carrier, ''), 'Sem operadora') as nome, count(*) as total, sum(monthly_cost) as custo")
                    ->groupBy('nome')->orderBy('nome')->get(),
            ],
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
            'carriers' => PhoneLine::query()->whereNotNull('carrier')->distinct()->orderBy('carrier')->pluck('carrier'),
        ]);
    }

    public function export(Request $request, string $format): StreamedResponse
    {
        $rows = $this->listQuery($request)->lazy()->map(fn (PhoneLine $l) => [
            $l->formattedNumber(), $l->carrier, $l->typeLabel(), $l->plan, $l->monthly_cost === null ? null : (float) $l->monthly_cost,
            $l->iccid, $l->employee?->name, $l->sector?->name, $l->phone?->label(), $l->statusLabel(), $l->notes,
        ]);

        return SpreadsheetExport::download('linhas-'.now()->format('Y-m-d'), [
            'Número', 'Operadora', 'Tipo', 'Plano', 'Valor mensal', 'Chip (ICCID)', 'Com quem está', 'Setor', 'Aparelho', 'Situação', 'Observações',
        ], $rows, $format);
    }

    private function listQuery(Request $request): Builder
    {
        return PhoneLine::query()->with(['employee:id,name', 'sector:id,name', 'phone:id,brand,model,phone_number'])
            ->when($request->input('q'), function ($q, $t) {
                $digits = preg_replace('/\D/', '', $t);
                $q->where(fn ($w) => $w->whereContains('plan', $t)->orWhereContains('notes', $t)
                    ->orWhereHas('employee', fn ($e) => $e->whereContains('name', $t))
                    ->when(strlen($digits) >= 3, fn ($w) => $w->orWhereContains('number', $digits)->orWhereContains('iccid', $digits)));
            })
            ->when($request->input('operadora'), fn ($q, $c) => $q->where('carrier', $c))
            ->when($request->integer('setor'), fn ($q, $id) => $q->where('sector_id', $id))
            ->when(isset(PhoneLine::STATUSES[$request->input('situacao')]), fn ($q) => $q->where('status', $request->input('situacao')),
                fn ($q) => $q->active())
            ->orderBy('number');
    }

    public function create(): View
    {
        return $this->form(new PhoneLine);
    }

    public function store(Request $request): RedirectResponse
    {
        $line = PhoneLine::create($this->validated($request) + ['updated_by' => $request->user()->id]);

        return redirect()->route('phone-lines.index')->with('status', "Linha {$line->formattedNumber()} cadastrada.");
    }

    public function edit(PhoneLine $phoneLine): View
    {
        return $this->form($phoneLine);
    }

    public function update(Request $request, PhoneLine $phoneLine): RedirectResponse
    {
        $phoneLine->update($this->validated($request, $phoneLine) + ['updated_by' => $request->user()->id]);

        return redirect()->route('phone-lines.index')->with('status', "Linha {$phoneLine->formattedNumber()} atualizada.");
    }

    public function destroy(PhoneLine $phoneLine): RedirectResponse
    {
        $phoneLine->delete();

        return redirect()->route('phone-lines.index')->with('status', "Linha {$phoneLine->formattedNumber()} excluída.");
    }

    private function form(PhoneLine $line): View
    {
        return view('phone-lines.form', [
            'line' => $line,
            'employees' => Employee::active()->orderBy('name')->get(['id', 'name']),
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
            'phones' => Phone::orderBy('brand')->orderBy('model')->get(['id', 'brand', 'model', 'phone_number']),
            'carriers' => collect(PhoneLine::CARRIERS)->merge(PhoneLine::query()->whereNotNull('carrier')->distinct()->pluck('carrier'))->unique()->sort()->values(),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?PhoneLine $line = null): array
    {
        // Número e chip: só os dígitos (aceita colar "(19) 99999-0000").
        $request->merge([
            'number' => preg_replace('/\D/', '', (string) $request->input('number')),
            'iccid' => preg_replace('/\D/', '', (string) $request->input('iccid')) ?: null,
        ]);

        return $request->validate([
            'number' => ['required', 'digits_between:8,13', Rule::unique('phone_lines')->ignore($line)],
            'carrier' => ['nullable', 'string', 'max:40'],
            'type' => ['required', Rule::in(array_keys(PhoneLine::TYPES))],
            'plan' => ['nullable', 'string', 'max:255'],
            'monthly_cost' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'iccid' => ['nullable', 'digits_between:18,22'],
            'employee_id' => ['nullable', 'exists:employees,id'],
            'sector_id' => ['nullable', 'exists:sectors,id'],
            'phone_id' => ['nullable', 'exists:phones,id'],
            'status' => ['required', Rule::in(array_keys(PhoneLine::STATUSES))],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'number.unique' => 'Este número já está cadastrado.',
            'number.digits_between' => 'Informe o número com DDD (ex.: (19) 99999-0000).',
            'iccid.digits_between' => 'O número do chip (ICCID) tem de 19 a 20 dígitos, impresso no chip.',
        ], [
            'number' => 'número', 'carrier' => 'operadora', 'type' => 'tipo', 'plan' => 'plano', 'monthly_cost' => 'valor mensal',
            'iccid' => 'chip', 'employee_id' => 'com quem está', 'sector_id' => 'setor', 'phone_id' => 'aparelho', 'status' => 'situação',
        ]);
    }
}
