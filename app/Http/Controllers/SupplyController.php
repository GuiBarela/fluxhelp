<?php

namespace App\Http\Controllers;

use App\Models\Sector;
use App\Models\SupplyItem;
use App\Models\SupplyMovement;
use App\Models\User;
use App\Notifications\SupplyLowNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Estoques dos setores (limpeza, cozinha...). Cada setor cuida do próprio; quem tem "estoques" cuida de todos.
 * Ao chegar no mínimo, o setor escolhido em "avisar" (ex.: Compras) recebe e-mail — uma vez até repor.
 */
class SupplyController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $all = SupplyItem::managesAll($user);
        abort_unless($all || ($user->sector_id && SupplyItem::where('sector_id', $user->sector_id)->exists()), 403);

        $items = SupplyItem::manageableBy($user)->with(['sector:id,name', 'alertSector:id,name'])
            ->when(! $request->boolean('inativos'), fn ($q) => $q->active())
            ->when($all && $request->integer('setor'), fn ($q) => $q->where('sector_id', $request->integer('setor')))
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->whereContains('name', $t)->orWhereContains('category', $t)))
            ->when($request->boolean('baixo'), fn ($q) => $q->low())
            ->orderBy('sector_id')->orderBy('category')->orderBy('name')->get();

        return view('supplies.index', [
            'groups' => $items->groupBy(fn (SupplyItem $i) => $i->sector->name),
            'low' => SupplyItem::manageableBy($user)->active()->low()->with('sector:id,name')->get(),
            'all' => $all,
            'sectors' => $all ? Sector::whereHas('supplyItems')->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        abort_unless(SupplyItem::managesAll($user) || $user->sector_id, 403);

        return $this->form(new SupplyItem([
            'sector_id' => $request->integer('setor') ?: $user->sector_id,
            'alert_sector_id' => SupplyItem::where('sector_id', $request->integer('setor') ?: $user->sector_id)->latest('id')->value('alert_sector_id'),
        ]), $user);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $this->validated($request);
        abort_unless(SupplyItem::managesAll($user) || (int) $data['sector_id'] === $user->sector_id, 403);
        $initial = (float) ($request->validate(
            ['initial_quantity' => ['nullable', SupplyItem::unitAllowsFraction($data['unit']) ? 'numeric' : 'integer', 'min:0', 'max:99999999']],
            ['initial_quantity.integer' => "Para {$data['unit']}, informe um número inteiro."],
            ['initial_quantity' => 'quantidade que tem hoje'],
        )['initial_quantity'] ?? 0);

        $item = DB::transaction(function () use ($data, $initial, $user) {
            $item = SupplyItem::create($data);
            if ($initial > 0) {
                $item->forceFill(['quantity' => $initial])->save();
                $item->movements()->create(['user_id' => $user->id, 'type' => 'entrada', 'quantity' => $initial, 'balance' => $initial, 'reason' => 'Saldo inicial', 'created_at' => now()]);
            }

            return $item;
        });

        return redirect()->route('supplies.index', ['setor' => $item->sector_id])->with('status', "“{$item->name}” cadastrado.");
    }

    public function show(Request $request, SupplyItem $supply): View
    {
        abort_unless($supply->canBeManagedBy($request->user()), 403);

        return view('supplies.show', [
            'item' => $supply->load(['sector:id,name', 'alertSector:id,name']),
            'movements' => $supply->movements()->with('user:id,name')->paginate(30),
        ]);
    }

    public function edit(Request $request, SupplyItem $supply): View
    {
        abort_unless($supply->canBeManagedBy($request->user()), 403);

        return $this->form($supply, $request->user());
    }

    public function update(Request $request, SupplyItem $supply): RedirectResponse
    {
        $user = $request->user();
        abort_unless($supply->canBeManagedBy($user), 403);
        $data = $this->validated($request, $supply);
        abort_unless(SupplyItem::managesAll($user) || (int) $data['sector_id'] === $user->sector_id, 403);

        $supply->update($data + ['active' => $request->boolean('active')]);
        $this->checkLow($supply->fresh(), $user);

        return redirect()->route('supplies.show', $supply)->with('status', 'Item atualizado.');
    }

    /** Entrada, saída ou contagem. O saldo nunca fica negativo. */
    public function move(Request $request, SupplyItem $supply): RedirectResponse
    {
        $user = $request->user();
        abort_unless($supply->canBeManagedBy($user), 403);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(SupplyMovement::TYPES))],
            'quantity' => ['required', $supply->allowsFraction() ? 'numeric' : 'integer', $request->input('type') === 'ajuste' ? 'min:0' : ($supply->allowsFraction() ? 'min:0.01' : 'min:1'), 'max:99999999'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], ['quantity.integer' => "Para {$supply->unit}, informe um número inteiro."], ['quantity' => 'quantidade', 'reason' => 'observação']);

        $result = DB::transaction(function () use ($supply, $data, $user) {
            $fresh = SupplyItem::whereKey($supply->id)->lockForUpdate()->first();
            $qty = (float) $data['quantity'];
            $balance = match ($data['type']) {
                'entrada' => (float) $fresh->quantity + $qty,
                'saida' => (float) $fresh->quantity - $qty,
                default => $qty,
            };
            if ($balance < 0) {
                return null;
            }

            $fresh->forceFill(['quantity' => $balance])->save();
            $fresh->movements()->create(['user_id' => $user->id, 'type' => $data['type'], 'quantity' => $qty, 'balance' => $balance, 'reason' => $data['reason'] ?? null, 'created_at' => now()]);

            return $fresh;
        });

        if (! $result) {
            return back()->withErrors(['quantity' => 'Saldo insuficiente: há só '.SupplyItem::fmt($supply->quantity)." {$supply->unit} de {$supply->name}."])->withInput();
        }

        $alerted = $this->checkLow($result, $user);

        return back()->with('status', SupplyMovement::TYPES[$data['type']]." registrada: {$result->name} agora tem ".SupplyItem::fmt($result->quantity)." {$result->unit}."
            .($alerted ? " Estoque baixo: {$alerted} foi avisado por e-mail." : ''));
    }

    /**
     * Chegou no mínimo pela primeira vez desde a última reposição? Avisa o setor escolhido.
     * Retorna o nome de quem foi avisado (ou null).
     */
    private function checkLow(SupplyItem $item, User $actor): ?string
    {
        if (! $item->isLow()) {
            if ($item->low_alerted_at) {
                $item->forceFill(['low_alerted_at' => null])->save(); // reposto: o próximo aviso volta a valer
            }

            return null;
        }
        if ($item->low_alerted_at || ! $item->active) {
            return null;
        }

        $item->loadMissing(['sector', 'alertSector']);
        $target = $item->alertSector ?? $item->sector;
        $to = User::where('active', true)->where('sector_id', $target->id)->get();
        if ($to->isEmpty()) {
            return null;
        }

        Notification::send($to, new SupplyLowNotification($item, $actor->name));
        $item->forceFill(['low_alerted_at' => now()])->save();

        return "o setor {$target->name}";
    }

    private function form(SupplyItem $item, User $user): View
    {
        $all = SupplyItem::managesAll($user);

        return view('supplies.form', [
            'item' => $item,
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
            'ownSectors' => $all ? Sector::orderBy('name')->get(['id', 'name']) : Sector::whereKey($user->sector_id)->get(['id', 'name']),
            'categories' => SupplyItem::whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?SupplyItem $item = null): array
    {
        $fraction = SupplyItem::unitAllowsFraction($request->input('unit'));

        return $request->validate([
            'sector_id' => ['required', 'exists:sectors,id'],
            'name' => ['required', 'string', 'max:255', Rule::unique('supply_items')->where('sector_id', $request->input('sector_id'))->ignore($item)],
            'category' => ['nullable', 'string', 'max:100'],
            'unit' => ['required', Rule::in(array_keys(SupplyItem::UNITS))],
            'min_quantity' => ['required', $fraction ? 'numeric' : 'integer', 'min:0', 'max:99999999'],
            'alert_sector_id' => ['nullable', 'exists:sectors,id'],
            'location' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], ['name.unique' => 'Este setor já tem um item com esse nome.', 'min_quantity.integer' => 'Para esta unidade, o mínimo precisa ser um número inteiro.'], [
            'sector_id' => 'setor', 'name' => 'nome', 'unit' => 'unidade', 'min_quantity' => 'estoque mínimo', 'alert_sector_id' => 'setor avisado',
        ]);
    }
}
