<?php

namespace App\Services\Import;

use App\Enums\Permission;
use App\Models\Employee;
use App\Models\Sector;
use App\Models\User;
use App\Support\EmailAddress;
use App\Support\Spreadsheet\SpreadsheetReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Importa o diretório de funcionários a partir de uma planilha.
 * Colunas: nome*, email, setor, cargo, telefone, ramal, ativo.
 * Quem já existe é reconhecido pelo e-mail (ou, sem e-mail, pelo nome).
 * A ficha é ligada sozinha à conta do painel que tiver o mesmo e-mail.
 */
class EmployeeImporter
{
    public const COLUMNS = [
        'nome' => ['name', 'nome completo', 'funcionario', 'colaborador'],
        'email' => ['e-mail', 'email corporativo'],
        'setor' => ['departamento', 'area', 'department'],
        'cargo' => ['funcao', 'job title', 'job_title'],
        'telefone' => ['celular', 'phone', 'fone', 'whatsapp'],
        'ramal' => ['extension', 'ramal interno'],
        'ativo' => ['status', 'situacao', 'active'],
        'gestor' => ['gestor imediato', 'superior', 'superior imediato', 'lider', 'chefe', 'manager', 'responde a'],
        'local' => ['unidade', 'filial', 'cidade', 'localidade', 'sede'],
    ];

    public const TEMPLATE_HEADERS = ['nome', 'email', 'setor', 'cargo', 'telefone', 'ramal', 'ativo', 'gestor', 'local'];

    public const TEMPLATE_EXAMPLES = [
        ['Maria Souza', 'maria.souza@empresa.com.br', 'Financeiro', 'Gerente financeira', '(11) 98888-7777', '2101', 'sim', '', 'Contagem'],
        ['João Lima', 'joao.lima@empresa.com.br', 'Financeiro', 'Analista financeiro', '', '2205', 'sim', 'maria.souza@empresa.com.br', 'Campinas'],
    ];

    /**
     * @param  list<array{line:int, data:array<string,string>}>  $rows
     */
    public function import(array $rows, bool $updateExisting, bool $createSectors): ImportResult
    {
        $result = new ImportResult;
        $plan = [];
        $seen = [];
        $byEmail = Employee::whereNotNull('email')->get()->keyBy(fn (Employee $e) => Str::lower($e->email));
        $byName = Employee::all()->groupBy(fn (Employee $e) => SpreadsheetReader::normalize($e->name));
        $sectors = Sector::all()->keyBy(fn (Sector $s) => SpreadsheetReader::normalize($s->name));
        $newSectors = [];

        foreach ($rows as ['line' => $line, 'data' => $d]) {
            $name = trim($d['nome'] ?? '');
            $email = EmailAddress::normalize($d['email'] ?? '');
            $sectorName = trim($d['setor'] ?? '');
            $sectorKey = SpreadsheetReader::normalize($sectorName);
            $active = $this->parseBool($d['ativo'] ?? '');

            $v = Validator::make(
                ['nome' => $name, 'email' => $email, 'cargo' => $d['cargo'] ?? '', 'telefone' => $d['telefone'] ?? '', 'ramal' => $d['ramal'] ?? '', 'setor' => $sectorName, 'gestor' => $d['gestor'] ?? ''],
                [
                    'nome' => ['required', 'max:255'],
                    'gestor' => ['nullable', 'max:255'],
                    'email' => ['nullable', 'email', 'max:255'],
                    'setor' => ['nullable', 'max:100'],
                    'cargo' => ['nullable', 'max:100'],
                    'telefone' => ['nullable', 'max:30', 'regex:/^[0-9 ()+\-.]+$/'],
                    'ramal' => ['nullable', 'max:10', 'regex:/^[0-9]+$/'],
                ],
                ['telefone.regex' => 'O telefone só pode ter números, espaços, parênteses, + e -.', 'ramal.regex' => 'O ramal só pode ter números.'],
                ['nome' => 'nome', 'email' => 'e-mail', 'setor' => 'setor', 'cargo' => 'cargo', 'telefone' => 'telefone', 'ramal' => 'ramal'],
            );
            foreach ($v->errors()->all() as $msg) {
                $result->error($line, $msg);
            }

            if ($sectorName !== '' && ! isset($sectors[$sectorKey])) {
                if ($createSectors) {
                    $newSectors[$sectorKey] ??= $sectorName;
                } else {
                    $result->error($line, "O setor “{$sectorName}” não está cadastrado. Crie em Administração → Setores, corrija o nome ou marque “criar setores que não existem”.");
                }
            }
            if ($active === null) {
                $result->error($line, "Valor “{$d['ativo']}” inválido na coluna ativo. Use sim ou não.");
            }
            if (trim($d['local'] ?? '') !== '' && ! Employee::matchLocation($d['local'])) {
                $result->error($line, "Local “{$d['local']}” não existe. Use: ".implode(', ', Employee::locations()).'.');
            }

            $key = $email !== '' ? $email : 'nome:'.SpreadsheetReader::normalize($name);
            if (isset($seen[$key])) {
                $result->error($line, ($email !== '' ? "O e-mail {$email}" : "O nome {$name}")." aparece repetido (também na linha {$seen[$key]}).");
            }
            $seen[$key] = $line;

            // Já existe? Pelo e-mail; sem e-mail, pelo nome (só se houver uma ficha com esse nome).
            $current = $email !== '' ? ($byEmail[$email] ?? null) : null;
            if (! $current && $email === '') {
                $sameName = $byName[SpreadsheetReader::normalize($name)] ?? collect();
                $current = $sameName->count() === 1 ? $sameName->first() : null;
            }

            if ($current && ! $updateExisting) {
                $result->skipped++;
                $result->warn($line, "{$name} já está no diretório — ignorado (marque “atualizar existentes” para alterar).");

                continue;
            }

            $plan[] = compact('line', 'name', 'email', 'sectorKey', 'active', 'current', 'd');
        }

        if ($result->failed()) {
            return $result;
        }

        DB::transaction(function () use ($plan, $newSectors, &$sectors, $result) {
            foreach ($newSectors as $key => $sectorName) {
                $sector = Sector::create(['name' => $sectorName]);
                $sector->syncPermissions(Permission::defaults()); // setor novo: só o uso geral
                $sectors[$key] = $sector;
            }

            $users = User::all()->keyBy(fn (User $u) => Str::lower($u->email));
            $managerLinks = [];

            foreach ($plan as ['line' => $line, 'name' => $name, 'email' => $email, 'sectorKey' => $sectorKey, 'active' => $active, 'current' => $current, 'd' => $d]) {
                $data = array_filter([
                    'name' => $name,
                    'email' => $email ?: null,
                    'sector_id' => $sectorKey !== '' ? $sectors[$sectorKey]->id : null,
                    'job_title' => trim($d['cargo'] ?? '') ?: null,
                    'phone' => trim($d['telefone'] ?? '') ?: null,
                    'extension' => trim($d['ramal'] ?? '') ?: null,
                    'location' => Employee::matchLocation($d['local'] ?? null),
                ], fn ($v) => $v !== null); // vazio na planilha não apaga o que já está cadastrado

                if (($d['ativo'] ?? '') !== '' || ! $current) {
                    $data['active'] = $active ?? true;
                }

                // Liga à conta do painel com o mesmo e-mail (se ainda não estiver ligada a outra ficha).
                $user = $email !== '' ? ($users[$email] ?? null) : null;
                if ($user && ! ($current?->user_id) && ! Employee::where('user_id', $user->id)->where('id', '!=', $current?->id ?? 0)->exists()) {
                    $data['user_id'] = $user->id;
                }

                if ($current) {
                    $current->update($data);
                    $result->updated++;
                    $employee = $current;
                } else {
                    $employee = Employee::create($data);
                    $result->created++;
                }

                if (trim($d['gestor'] ?? '') !== '') {
                    $managerLinks[] = [$employee, trim($d['gestor']), $line];
                }
            }

            // Gestor imediato: depois de todos gravados (o gestor pode estar mais abaixo na planilha).
            $this->linkManagers($managerLinks, $result);
        });

        return $result;
    }

    /**
     * Liga cada pessoa ao gestor informado (pelo e-mail ou pelo nome). Problemas viram avisos:
     * a pessoa é importada mesmo assim, só sem gestor.
     *
     * @param  list<array{0: Employee, 1: string, 2: int}>  $links
     */
    private function linkManagers(array $links, ImportResult $result): void
    {
        if ($links === []) {
            return;
        }

        $all = Employee::all();
        $byEmail = $all->filter(fn (Employee $e) => $e->email)->keyBy(fn (Employee $e) => Str::lower($e->email));
        $byName = $all->groupBy(fn (Employee $e) => SpreadsheetReader::normalize($e->name));

        foreach ($links as [$employee, $ref, $line]) {
            $manager = $byEmail[Str::lower($ref)] ?? null;
            if (! $manager) {
                $sameName = $byName[SpreadsheetReader::normalize($ref)] ?? collect();
                if ($sameName->count() > 1) {
                    $result->warn($line, "Há mais de uma pessoa chamada “{$ref}”: use o e-mail do gestor. {$employee->name} ficou sem gestor.");

                    continue;
                }
                $manager = $sameName->first();
            }

            if (! $manager) {
                $result->warn($line, "Gestor “{$ref}” não encontrado no diretório. {$employee->name} ficou sem gestor.");
            } elseif ($manager->is($employee) || $employee->wouldCreateCycle($manager->id)) {
                $result->warn($line, "{$employee->name} não pode ter “{$ref}” como gestor (ficaria em círculo).");
            } elseif ($employee->manager_id !== $manager->id) {
                $employee->update(['manager_id' => $manager->id]);
            }
        }
    }

    /** @return bool|null  null = inválido; vazio conta como "sim" */
    private function parseBool(string $value): ?bool
    {
        $v = SpreadsheetReader::normalize($value);

        return match (true) {
            in_array($v, ['', 'sim', 's', 'yes', 'y', '1', 'true', 'ativo', 'ativa', 'x'], true) => true,
            in_array($v, ['nao', 'n', 'no', '0', 'false', 'inativo', 'inativa', 'desligado'], true) => false,
            default => null,
        };
    }
}
