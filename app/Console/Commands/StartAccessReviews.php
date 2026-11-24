<?php

namespace App\Console\Commands;

use App\Services\AccessReviewStarter;
use Illuminate\Console\Command;

/** Abre a revisão de acessos do trimestre (agendado no 1º dia de cada trimestre). */
class StartAccessReviews extends Command
{
    protected $signature = 'acessos:revisao';

    protected $description = 'Abre a revisão trimestral de acessos por setor e avisa os gestores';

    public function handle(AccessReviewStarter $starter): int
    {
        $created = $starter->start();

        $this->info($created->isEmpty()
            ? 'Nenhuma revisão nova (as deste trimestre já foram abertas).'
            : "{$created->count()} revisão(ões) aberta(s): ".$created->map->groupName()->join(', ').'.');

        return self::SUCCESS;
    }
}
