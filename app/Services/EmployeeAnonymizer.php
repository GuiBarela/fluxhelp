<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\EmployeeProcess;
use App\Models\SavedView;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Anonimização (LGPD) depois do desligamento: tira do painel os dados pessoais de quem saiu,
 * mantendo os chamados e o histórico (com "Ex-funcionário #N" no lugar do nome).
 *
 * - Ficha do diretório: nome trocado, e-mail/telefone/ramal/cargo apagados, inativa.
 * - Processo de desligamento e o chamado dele: nome trocado, observações apagadas.
 * - Conta do painel (opcional): nome e e-mail trocados, senha aleatória, desativada,
 *   sessões, notificações e filas salvas apagadas.
 *
 * As alterações são gravadas SEM o "antes" na auditoria (senão o nome ficaria guardado lá);
 * a evidência é um registro "Anonimizou" com quem fez e quando.
 */
class EmployeeAnonymizer
{
    public function anonymize(EmployeeProcess $process, User $by, bool $includeAccount): void
    {
        $employee = $process->employee;
        $account = $includeAccount ? $employee?->user : null;
        $label = 'Ex-funcionário #'.($employee?->id ?? $process->id);
        $realName = $process->person_name;

        DB::transaction(function () use ($process, $employee, $account, $label, $realName, $by) {
            if ($employee) {
                $employee->forceFill([
                    'name' => $label, 'email' => null, 'phone' => null, 'extension' => null,
                    'job_title' => null, 'active' => false, 'user_id' => null,
                ])->saveQuietly();
            }

            if ($account) {
                $account->forceFill([
                    'name' => 'Ex-usuário #'.$account->id,
                    'email' => "anonimizado-{$account->id}@anonimizado.invalid",
                    'password' => Str::password(40),
                    'remember_token' => null,
                    'active' => false,
                    'role' => Role::Usuario,
                    'sector_id' => null,
                ])->saveQuietly();

                DB::table('sessions')->where('user_id', $account->id)->delete();
                $account->notifications()->delete();
                SavedView::where('user_id', $account->id)->delete();
            }

            // O chamado da TI sobre o desligamento também citava o nome.
            if ($process->ticket && $realName !== '') {
                $process->ticket->forceFill([
                    'title' => str_ireplace($realName, $label, $process->ticket->title),
                    'description' => str_ireplace($realName, $label, $process->ticket->description),
                ])->saveQuietly();
            }

            $process->forceFill([
                'person_name' => $label,
                'notes' => null,
                'job_title' => null,
                'anonymized_at' => now(),
                'anonymized_by' => $by->id,
            ])->saveQuietly();

            AuditLog::record('anonimizado', 'Funcionário', $employee?->id, $label.($account ? ' (e a conta do painel)' : ''), actor: $by);
        });
    }
}
