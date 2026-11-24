<?php

namespace App\Console\Commands;

use App\Enums\Permission;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\FleetAlertNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Frota: avisa quem cuida (rotina "frota") de seguro, licenciamento e revisão vencendo.
 * Dispara a 30, 15, 7, 1 dia(s) e no dia; vencido ou revisão por km, toda segunda.
 */
class CheckFleetDeadlines extends Command
{
    protected $signature = 'frota:alertas';

    protected $description = 'Avisa seguro, licenciamento e revisões dos veículos perto de vencer';

    public function handle(): int
    {
        $items = Vehicle::where('status', '!=', 'inativo')->get()
            ->flatMap(fn (Vehicle $v) => array_map(fn ($i) => $i + ['vehicle' => $v], $v->dueItems()))
            ->filter(fn ($i) => $i['days'] === null || $i['days'] < 0 ? today()->isMonday() : in_array($i['days'], [30, 15, 7, 1, 0], true))
            ->values();

        if ($items->isEmpty()) {
            $this->info('Nada a avisar.');

            return self::SUCCESS;
        }

        $to = User::withAnyPermission([Permission::Fleet])->get();
        Notification::send($to, new FleetAlertNotification($items->map(fn ($i) => [
            'plate' => $i['vehicle']->plate, 'model' => $i['vehicle']->model, 'vehicle_id' => $i['vehicle']->id,
            'what' => $i['what'], 'date' => $i['date']?->toDateString(), 'days' => $i['days'], 'overdue' => $i['overdue'],
        ])->all()));

        $this->info("Avisos: {$items->count()} item(ns) para {$to->count()} pessoa(s).");

        return self::SUCCESS;
    }
}
