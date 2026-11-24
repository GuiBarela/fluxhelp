<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Sector;
use App\Models\User;
use App\Support\Subscription;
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

        Subscription::guardTechnicians(fn () => User::create($data), 'role');

        return redirect()->route('admin.users.index')->with('status', 'Usuário criado.');
    }

    public function edit(Request $request, User $user): View
    {
        $this->guardSuperAdmin($request, $user);

        return $this->form($user);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->guardSuperAdmin($request, $user);
        $data = $this->validated($request, $user);
        $newRole = Role::from($data['role']);

        // Evita que o admin se tranque fora do sistema (nem rebaixa o próprio perfil).
        if ($user->is($request->user()) && ($newRole !== $user->role || ! $data['active'])) {
            return back()->withErrors(['role' => 'Você não pode mudar o seu próprio perfil nem se desativar. Peça a outro administrador.'])->withInput();
        }

        // Sempre fica pelo menos um superadministrador ativo.
        if ($user->isSuperAdmin() && ($newRole !== Role::SuperAdmin || ! $data['active'])
            && User::where('role', Role::SuperAdmin->value)->where('active', true)->whereKeyNot($user->id)->doesntExist()) {
            return back()->withErrors(['role' => 'Este é o único superadministrador ativo: promova outra pessoa antes.'])->withInput();
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }

        Subscription::guardTechnicians(fn () => $user->update($data), 'role');

        return redirect()->route('admin.users.index')->with('status', 'Usuário atualizado.');
    }

    /** Conta de superadministrador: só outro superadministrador mexe. */
    private function guardSuperAdmin(Request $request, User $user): void
    {
        abort_if($user->isSuperAdmin() && ! $request->user()->isSuperAdmin(), 403, 'Só um superadministrador altera esta conta.');
    }

    private function form(User $user): View
    {
        return view('admin.users.form', [
            'user' => $user,
            'sectors' => Sector::with('permissions')->orderBy('name')->get(),
            'roles' => Role::assignableBy(request()->user()->role),
        ]);
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'sector_id' => ['nullable', 'exists:sectors,id'],
            'role' => ['required', Rule::in(array_map(fn (Role $r) => $r->value, Role::assignableBy($request->user()->role)))],
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::defaults()],
        ], ['role.in' => 'Só um superadministrador pode dar o perfil de superadministrador.']);

        $data['active'] = $request->boolean('active');

        return $data;
    }
}
