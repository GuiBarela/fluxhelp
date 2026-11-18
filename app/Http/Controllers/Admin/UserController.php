<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $users = User::query()
            ->with('sector')
            ->withCount(['requestedTickets', 'assignedTickets'])
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($q) => $q
                ->whereContains('name', $t)
                ->orWhereContains('email', $t)
                ->orWhereHas('sector', fn ($s) => $s->whereContains('name', $t))))
            ->when(Role::tryFrom((string) $request->input('role')), fn ($q, $r) => $q->where('role', $r))
            ->when($request->integer('setor'), fn ($q, $sectorId) => $q->where('sector_id', $sectorId))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(): View
    {
        return $this->form(new User);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        User::create($data);

        return redirect()->route('admin.users.index')->with('status', 'Usuário criado.');
    }

    public function edit(User $user): View
    {
        return $this->form($user);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);

        // Evita que o admin se tranque fora do sistema.
        if ($user->is($request->user()) && ($data['role'] !== Role::Admin->value || ! $data['active'])) {
            return back()->withErrors(['role' => 'Você não pode remover seu próprio acesso de administrador nem se desativar.'])->withInput();
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $user->update($data);

        return redirect()->route('admin.users.index')->with('status', 'Usuário atualizado.');
    }

    /** Pessoa perdeu o celular: apaga a chave para ela configurar o aplicativo de novo. */
    public function resetTwoFactor(User $user): RedirectResponse
    {
        $user->disableTwoFactor();

        return back()->with('status', "Verificação em duas etapas de {$user->name} redefinida.");
    }

    private function form(User $user): View
    {
        return view('admin.users.form', [
            'user' => $user,
            'sectors' => Sector::with('permissions')->orderBy('name')->get(),
        ]);
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'sector_id' => ['nullable', 'exists:sectors,id'],
            'role' => ['required', Rule::enum(Role::class)],
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::defaults()],
        ]);

        $data['active'] = $request->boolean('active');

        return $data;
    }
}
