<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Phone;
use App\Models\PhoneLog;
use App\Support\Spreadsheet\SpreadsheetExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Controle de celulares (rotina "celulares"). Não guarda senhas.
 * A senha nunca vai para o HTML nem para a planilha: só pelo "Mostrar", que fica registrado.
 */
class PhoneController extends Controller
{
    public function index(Request $request): View
    {
        return view('phones.index', [
            'phones' => $this->listQuery($request)->paginate(30)->withQueryString(),
            'brands' => Phone::query()->selectRaw('brand, count(*) as total')->groupBy('brand')->orderBy('brand')->pluck('total', 'brand'),
            'total' => Phone::count(),
        ]);
    }

    /** Planilha com tudo, MENOS a senha. */
    public function export(Request $request, string $format): StreamedResponse
    {
        $rows = $this->listQuery($request)->lazy()->map(fn (Phone $p) => [
            $p->brand, $p->model, $p->phone_number, $p->color, $p->imei, $p->imei2,
            $p->email, $p->recovery_email, $p->employee?->name, $p->notes,
        ]);

        return SpreadsheetExport::download('celulares-'.now()->format('Y-m-d'), [
            'Marca', 'Modelo', 'Número', 'Cor', 'IMEI', 'IMEI 2', 'E-mail', 'E-mail de recuperação', 'Com quem está', 'Observações',
        ], $rows, $format);
    }

    private function listQuery(Request $request): Builder
    {
        return Phone::query()->with(['employee:id,name', 'editor:id,name'])
            ->when($request->input('q'), function ($q, $t) {
                $digits = preg_replace('/\D/', '', $t);
                $q->where(fn ($w) => $w->whereContains('model', $t)->orWhereContains('brand', $t)->orWhereContains('email', $t)
                    ->orWhereContains('phone_number', $t)->orWhereContains('notes', $t)
                    ->orWhereHas('employee', fn ($e) => $e->whereContains('name', $t))
                    ->when(strlen($digits) >= 4, fn ($w) => $w->orWhereContains('imei', $digits)->orWhereContains('imei2', $digits)));
            })
            ->when($request->input('marca'), fn ($q, $b) => $q->where('brand', $b))
            ->orderBy('brand')->orderBy('model');
    }

    public function create(): View
    {
        return $this->form(new Phone);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($data, $request) {
            $phone = Phone::create($data + ['updated_by' => $request->user()->id]);
            PhoneLog::record($request, $phone, 'criou');
        });

        return redirect()->route('phones.index')->with('status', 'Celular cadastrado.');
    }

    public function edit(Phone $phone): View
    {
        return $this->form($phone);
    }

    public function update(Request $request, Phone $phone): RedirectResponse
    {
        $data = $this->validated($request, $phone);
        DB::transaction(function () use ($phone, $data, $request) {
            $phone->update($data + ['updated_by' => $request->user()->id]);
            PhoneLog::record($request, $phone, 'alterou');
        });

        return redirect()->route('phones.index')->with('status', 'Celular atualizado.');
    }

    public function destroy(Request $request, Phone $phone): RedirectResponse
    {
        DB::transaction(function () use ($phone, $request) {
            PhoneLog::record($request, $phone, 'excluiu');
            $phone->delete();
        });

        return redirect()->route('phones.index')->with('status', "{$phone->label()} excluído.");
    }

    public function logs(): View
    {
        return view('phones.logs', ['logs' => PhoneLog::with('user:id,name')->latest('created_at')->latest('id')->paginate(50)]);
    }

    private function form(Phone $phone): View
    {
        return view('phones.form', [
            'phone' => $phone,
            'employees' => Employee::active()->orderBy('name')->get(['id', 'name']),
            'brands' => Phone::query()->distinct()->orderBy('brand')->pluck('brand')
                ->merge(['Apple', 'Samsung', 'Motorola', 'Xiaomi'])->unique()->sort()->values(),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Phone $phone = null): array
    {
        // IMEI: só os números (aceita colar com espaços ou traços).
        $request->merge([
            'imei' => preg_replace('/\D/', '', (string) $request->input('imei')) ?: null,
            'imei2' => preg_replace('/\D/', '', (string) $request->input('imei2')) ?: null,
        ]);

        $data = $request->validate([
            'brand' => ['required', 'string', 'max:60'],
            'model' => ['required', 'string', 'max:100'],
            'phone_number' => ['nullable', 'string', 'max:30'],
            'color' => ['nullable', 'string', 'max:40'],
            'imei' => ['nullable', 'digits_between:14,16', Rule::unique('phones')->ignore($phone)],
            'imei2' => ['nullable', 'digits_between:14,16', 'different:imei'],
            'email' => ['nullable', 'email', 'max:255'],
            'recovery_email' => ['nullable', 'email', 'max:255'],
            'employee_id' => ['nullable', 'exists:employees,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'imei.digits_between' => 'O IMEI tem 15 números (disque *#06# no aparelho para ver).',
            'imei2.digits_between' => 'O IMEI 2 tem 15 números (disque *#06# no aparelho para ver).',
            'imei.unique' => 'Já existe um celular com este IMEI.',
            'imei2.different' => 'O IMEI 2 não pode ser igual ao IMEI 1.',
        ], [
            'brand' => 'marca', 'model' => 'modelo', 'phone_number' => 'número', 'color' => 'cor', 'email' => 'e-mail',
            'recovery_email' => 'e-mail de recuperação', 'employee_id' => 'com quem está', 'notes' => 'observações',
        ]);

        return $data;
    }
}
