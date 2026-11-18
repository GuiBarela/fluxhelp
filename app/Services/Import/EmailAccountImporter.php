<?php

namespace App\Services\Import;

use App\Models\EmailAccount;
use App\Models\Employee;
use App\Models\VaultLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Importa contas para o cofre a partir de uma planilha.
 * Colunas: email*, senha*, funcionario (nome ou e-mail), provedor, observacoes.
 */
class EmailAccountImporter
{
    /** Campo oficial => outros títulos aceitos na 1ª linha da planilha. */
    public const COLUMNS = [
        'email' => ['e-mail', 'conta', 'endereco', 'login', 'usuario'],
        'senha' => ['password', 'pass', 'senha atual'],
        'funcionario' => ['funcionário', 'nome', 'colaborador', 'responsavel', 'dono'],
        'provedor' => ['provider', 'servico', 'plataforma'],
        'observacoes' => ['observações', 'obs', 'notas', 'notes', 'comentarios'],
    ];

    public const TEMPLATE_HEADERS = ['email', 'senha', 'funcionario', 'provedor', 'observacoes'];

    public const TEMPLATE_EXAMPLES = [
        ['maria.souza@empresa.com.br', 'Senha@Exemplo1', 'Maria Souza', 'Microsoft 365', 'MFA no celular corporativo'],
        ['comercial@empresa.com.br', 'Senha@Exemplo2', '', 'Google Workspace', 'Caixa compartilhada do comercial'],
    ];

    /**
     * @param  list<array{line:int, data:array<string,string>}>  $rows
     */
    public function import(array $rows, bool $updateExisting, Request $request): ImportResult
    {
        $result = new ImportResult;
        $plan = [];
        $seen = [];

        $employees = Employee::all(['id', 'name', 'email']);
        $byEmail = $employees->keyBy(fn ($e) => Str::lower((string) $e->email));
        $byName = $employees->keyBy(fn ($e) => Str::lower(Str::ascii($e->name)));
        $existing = EmailAccount::all()->keyBy(fn ($a) => Str::lower($a->email));

        // 1ª passada: valida tudo, sem gravar nada.
        foreach ($rows as ['line' => $line, 'data' => $d]) {
            $email = Str::lower($d['email'] ?? '');
            $password = $d['senha'] ?? '';
            $current = $existing[$email] ?? null;

            $v = Validator::make(
                ['email' => $email, 'senha' => $password, 'provedor' => $d['provedor'] ?? '', 'observacoes' => $d['observacoes'] ?? ''],
                [
                    'email' => ['required', 'email', 'max:255'],
                    'senha' => [$current ? 'nullable' : 'required', 'max:255'],
                    'provedor' => ['nullable', 'max:100'],
                    'observacoes' => ['nullable', 'max:2000'],
                ],
                [],
                ['email' => 'e-mail', 'senha' => 'senha', 'provedor' => 'provedor', 'observacoes' => 'observações'],
            );

            foreach ($v->errors()->all() as $msg) {
                $result->error($line, $msg);
            }

            if ($email !== '' && isset($seen[$email])) {
                $result->error($line, "O e-mail {$email} aparece repetido (também na linha {$seen[$email]}).");
            }
            $seen[$email] = $line;

            if ($current && ! $updateExisting) {
                $result->skipped++;
                $result->warn($line, "{$email} já está no cofre — ignorada (marque “atualizar existentes” para trocar a senha).");

                continue;
            }

            // Funcionário: pela coluna (nome ou e-mail) ou, se vazia, pelo próprio e-mail da conta.
            $ref = trim($d['funcionario'] ?? '');
            $employee = $ref !== ''
                ? ($byEmail[Str::lower($ref)] ?? $byName[Str::lower(Str::ascii($ref))] ?? null)
                : ($byEmail[$email] ?? null);

            if ($ref !== '' && ! $employee) {
                $result->warn($line, "Funcionário “{$ref}” não encontrado no diretório — a conta será importada sem vínculo.");
            }

            $plan[] = compact('line', 'email', 'password', 'current', 'employee', 'd');
        }

        if ($result->failed()) {
            return $result;
        }

        // 2ª passada: grava tudo de uma vez (ou nada, se algo falhar).
        DB::transaction(function () use ($plan, $request, $result) {
            foreach ($plan as ['email' => $email, 'password' => $password, 'current' => $current, 'employee' => $employee, 'd' => $d]) {
                $data = array_filter([
                    'employee_id' => $employee?->id,
                    'provider' => $d['provedor'] ?? null,
                    'notes' => $d['observacoes'] ?? null,
                ], fn ($v) => $v !== null && $v !== '');

                if ($current) {
                    if ($password !== '') {
                        $data += ['password' => $password, 'password_changed_at' => now()];
                    }
                    $current->update($data + ['updated_by' => $request->user()->id]);
                    VaultLog::record($request, $current, 'importou');
                    $result->updated++;
                } else {
                    $account = EmailAccount::create($data + [
                        'email' => $email,
                        'password' => $password,
                        'password_changed_at' => now(),
                        'updated_by' => $request->user()->id,
                    ]);
                    VaultLog::record($request, $account, 'importou');
                    $result->created++;
                }
            }
        });

        return $result;
    }
}
