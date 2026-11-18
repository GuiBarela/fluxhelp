<?php

namespace App\Http\Controllers;

use App\Models\EmailAccount;
use App\Models\Employee;
use App\Models\VaultLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Cofre de e-mails do TI.
 * Proteções (ver routes/web.php): só equipe de TI (can:access-vault), senha da
 * conta reconfirmada a cada 15 min (password.confirm) e limite de requisições.
 * As senhas nunca vão para o HTML da listagem: só via "Mostrar", que é auditado.
 */
class VaultController extends Controller
{
    public function index(Request $request): View
    {
        $accounts = EmailAccount::query()
            ->with(['employee', 'editor'])
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($q) => $q
                ->whereContains('email', $t)
                ->orWhereHas('employee', fn ($q) => $q->whereContains('name', $t))))
            ->when($request->input('provedor'), fn ($q, $p) => $p === '(sem)'
                ? $q->where(fn ($q) => $q->whereNull('provider')->orWhere('provider', ''))
                : $q->where('provider', $p))
            ->orderBy('email')
            ->paginate(25)
            ->withQueryString();

        return view('vault.index', [
            'accounts' => $accounts,
            'providers' => EmailAccount::providers(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new EmailAccount);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($data, $request) {
            $account = EmailAccount::create($data + [
                'password_changed_at' => now(),
                'updated_by' => $request->user()->id,
            ]);
            VaultLog::record($request, $account, 'criou');
        });

        return redirect()->route('vault.index')->with('status', 'Conta adicionada ao cofre.');
    }

    public function edit(EmailAccount $account): View
    {
        return $this->form($account);
    }

    public function update(Request $request, EmailAccount $account): RedirectResponse
    {
        $data = $this->validated($request, $account);

        if (blank($data['password'] ?? null)) {
            unset($data['password']); // em branco = manter a senha atual
        } else {
            $data['password_changed_at'] = now();
        }

        DB::transaction(function () use ($account, $data, $request) {
            $account->update($data + ['updated_by' => $request->user()->id]);
            VaultLog::record($request, $account, 'alterou');
        });

        return redirect()->route('vault.index')->with('status', 'Conta atualizada.');
    }

    public function destroy(Request $request, EmailAccount $account): RedirectResponse
    {
        DB::transaction(function () use ($account, $request) {
            VaultLog::record($request, $account, 'excluiu');
            $account->delete();
        });

        return redirect()->route('vault.index')->with('status', "Conta {$account->email} removida do cofre.");
    }

    /** Devolve a senha (JSON) para o botão "Mostrar" e registra quem viu. */
    public function reveal(Request $request, EmailAccount $account): JsonResponse
    {
        VaultLog::record($request, $account, 'visualizou');

        return response()
            ->json(['password' => $account->password])
            ->header('Cache-Control', 'no-store, max-age=0');
    }

    public function logs(): View
    {
        return view('vault.logs', [
            'logs' => VaultLog::with('user')->latest('created_at')->latest('id')->paginate(50),
        ]);
    }

    private function form(EmailAccount $account): View
    {
        return view('vault.form', [
            'account' => $account,
            'employees' => Employee::active()->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    private function validated(Request $request, ?EmailAccount $account = null): array
    {
        return $request->validate([
            'email' => ['required', 'email', 'max:255', Rule::unique('email_accounts')->ignore($account)],
            'password' => [$account ? 'nullable' : 'required', 'string', 'max:255'],
            'employee_id' => ['nullable', 'exists:employees,id'],
            'provider' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
