<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Room;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Cadastro de salas: a tela edita todas de uma vez e grava tudo com um único "Salvar"
 * (alterações, salas novas e exclusões juntas, numa transação).
 */
class RoomController extends Controller
{
    public function index(): View
    {
        return view('admin.rooms.index', [
            'rooms' => Room::withCount([
                'bookings as future_bookings_count' => fn ($q) => $q->where('ends_at', '>=', now()),
                'bookings',
            ])->orderBy('name')->get(),
        ]);
    }

    /**
     * Recebe rooms[chave][campo]. Chave numérica = sala existente; "new_*" = sala nova.
     * rooms[chave][_delete]=1 marca a sala para exclusão.
     */
    public function save(Request $request): RedirectResponse
    {
        $input = $request->input('rooms', []);
        $existing = Room::withCount(['bookings as future_bookings_count' => fn ($q) => $q->where('ends_at', '>=', now())])
            ->get()->keyBy('id');

        $rules = [];
        $attributes = [];
        foreach ($input as $key => $row) {
            if ($this->isDeleted($row)) {
                continue;
            }
            $id = $this->existingId($key, $existing);
            $rules["rooms.$key.name"] = ['required', 'string', 'max:100', Rule::unique('rooms', 'name')->ignore($id)];
            $rules["rooms.$key.kind"] = ['required', Rule::in(array_keys(Room::KINDS))];
            $rules["rooms.$key.capacity"] = ['nullable', 'integer', 'min:1', 'max:1000'];
            $rules["rooms.$key.location"] = ['nullable', 'string', 'max:255'];
            $rules["rooms.$key.resources"] = ['nullable', 'string', 'max:255'];
            $attributes += [
                "rooms.$key.name" => 'nome da sala',
                "rooms.$key.kind" => 'tipo',
                "rooms.$key.capacity" => 'capacidade',
                "rooms.$key.location" => 'localização',
                "rooms.$key.resources" => 'recursos',
            ];
        }

        // "distinct" compara as salas entre si, por isso usa o curinga rooms.*.name
        $rules['rooms.*.name'] = ['distinct:ignore_case'];

        $request->validate($rules, ['rooms.*.name.distinct' => 'Há duas salas com o mesmo nome.'], $attributes);

        // Não exclui sala com reservas futuras (as pessoas perderiam a reserva sem aviso).
        $blocked = [];
        foreach ($input as $key => $row) {
            $room = ($id = $this->existingId($key, $existing)) ? $existing[$id] : null;
            if ($room && $this->isDeleted($row) && $room->future_bookings_count > 0) {
                $blocked["rooms.$key._delete"] = "A sala {$room->name} tem {$room->future_bookings_count} reserva(s) futura(s). Cancele-as ou apenas desative a sala.";
            }
        }
        if ($blocked) {
            throw ValidationException::withMessages($blocked);
        }

        $counts = ['criada' => 0, 'atualizada' => 0, 'excluída' => 0];

        DB::transaction(function () use ($input, $existing, &$counts) {
            foreach ($input as $key => $row) {
                $room = ($id = $this->existingId($key, $existing)) ? $existing[$id] : null;

                if ($this->isDeleted($row)) {
                    if ($room) {
                        $room->delete();
                        $counts['excluída']++;
                    }

                    continue;
                }

                $data = [
                    'name' => trim($row['name']),
                    'kind' => $row['kind'],
                    'capacity' => filled($row['capacity'] ?? null) ? (int) $row['capacity'] : null,
                    'location' => filled($row['location'] ?? null) ? trim($row['location']) : null,
                    'resources' => filled($row['resources'] ?? null) ? trim($row['resources']) : null,
                    'active' => filter_var($row['active'] ?? false, FILTER_VALIDATE_BOOLEAN),
                ];

                if ($room) {
                    $room->fill($data);
                    if ($room->isDirty()) {
                        $room->save();
                        $counts['atualizada']++;
                    }
                } else {
                    Room::create($data);
                    $counts['criada']++;
                }
            }
        });

        $summary = collect($counts)->filter()->map(fn ($n, $label) => "{$n} {$label}".($n > 1 ? 's' : ''))->join(', ');

        return redirect()->route('admin.rooms.index')
            ->with('status', $summary ? "Salas salvas: {$summary}." : 'Nenhuma alteração para salvar.');
    }

    private function existingId(string|int $key, $existing): ?int
    {
        return is_numeric($key) && $existing->has((int) $key) ? (int) $key : null;
    }

    private function isDeleted(array $row): bool
    {
        return filter_var($row['_delete'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }
}
