<?php

namespace App\Services\Import;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\Sector;
use App\Models\User;
use App\Notifications\WelcomeNotification;
use App\Support\EmailAddress;
use App\Support\Spreadsheet\SpreadsheetReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

/**
 * Importa usuários do sistema a partir de uma planilha.
 * Colunas: nome*, email*, setor, perfil, senha, ativo.
 * O setor precisa estar cadastrado (Admin → Setores): é ele que define o que a pessoa acessa.
 */
class UserImporter
{
    public const COLUMNS = [
        'nome' => ['name', 'nome completo', 'funcionario', 'colaborador'],
        'email' => ['e-mail', 'login', 'email corporativo'],
        'setor' => ['departamento', 'area', 'department'],
        'perfil' => ['papel', 'tipo', 'acesso', 'role', 'funcao no sistema'],
        'senha' => ['password', 'senha inicial'],
        'ativo' => ['status', 'situacao', 'active'],
    ];

    public const TEMPLATE_HEADERS = ['nome', 'email', 'setor', 'perfil', 'senha', 'ativo'];

    public const TEMPLATE_EXAMPLES = [
        ['Maria Souza', 'maria.souza@empresa.com.br', 'Financeiro', 'Usuário', '', 'sim'],
        ['João Lima', 'joao.lima@empresa.com.br', 'TI', 'Usuário', '', 'sim'],
        ['Paula Reis', 'paula.reis@empresa.com.br', 'RH', 'Administrador', '', 'sim'],
    ];

    /**
     * @param  list<array{line:int, data:array<string,string>}>  $rows
     */
    public function import(array $rows, User $admin, bool $updateExisting, bool $addToDirectory, bool $sendWelcome): ImportResult
    {
        $result = new ImportResult;
        $plan = [];
        $seen = [];
        $existing = User::all()->keyBy(fn ($u) => Str::lower($u->email));
        $sectors = Sector::all()->keyBy(fn (Sector $s) => SpreadsheetReader::normalize($s->name));

        foreach ($rows as ['line' => $line, 'data' => $d]) {
            $email = EmailAddress::normalize($d['email'] ?? '');
            $current = $existing[$email] ?? null;
            $role = $this->parseRole($d['perfil'] ?? '');
            $active = $this->parseBool($d['ativo'] ?? '');
            $password = $d['senha'] ?? '';
            $sectorName = trim($d['setor'] ?? '');
            $sector = $sectors[SpreadsheetReader::normalize($sectorName)] ?? null;

            $v = Validator::make(
                ['nome' => $d['nome'] ?? '', 'email' => $email, 'setor' => $d['setor'] ?? '', 'senha' => $password],
                [
                    'nome' => ['required', 'max:255'],
                    'email' => ['required', 'email', 'max:255'],
                    'setor' => ['nullable', 'max:100'],
                    'senha' => ['nullable', PasswordRule::defaults()],
                ],
                [],
                ['nome' => 'nome', 'email' => 'e-mail', 'setor' => 'setor', 'senha' => 'senha'],
            );
            foreach ($v->errors()->all() as $msg) {
                $result->error($line, $msg);
            }

            if ($role === false) {
                $result->error($line, in_array(SpreadsheetReader::normalize($d['perfil']), ['rh', 'tecnico', 'tecnico_ti'], true)
                    ? "O perfil “{$d['perfil']}” não existe mais: o acesso agora vem do setor. Use Usuário e informe o setor (ex.: TI ou RH)."
                    : "Perfil “{$d['perfil']}” inválido. Use Usuário ou Administrador.");
            }
            if ($sectorName !== '' && ! $sector) {
                $result->error($line, "O setor “{$sectorName}” não está cadastrado. Crie em Admin → Setores ou corrija o nome.");
            }
            if ($active === null) {
                $result->error($line, "Valor “{$d['ativo']}” inválido na coluna ativo. Use sim ou não.");
            }
            if ($email !== '' && isset($seen[$email])) {
                $result->error($line, "O e-mail {$email} aparece repetido (também na linha {$seen[$email]}).");
            }
            $seen[$email] = $line;

            if ($updateExisting && $current && $current->is($admin) && (($role && $role !== $current->role) || $active === false)) {
                $result->error($line, 'Esta linha mudaria o seu próprio perfil ou desativaria a sua conta. Remova-a da planilha.');
            }
            if ($updateExisting && $current && $current->isSuperAdmin() && ! $admin->isSuperAdmin()) {
                $result->error($line, "{$email} é superadministrador: só outro superadministrador altera essa conta. Remova a linha da planilha.");
            }

            if ($current && ! $updateExisting) {
                $result->skipped++;
                $result->warn($line, "{$email} já tem conta — ignorado (marque “atualizar existentes” para alterar nome, setor, perfil e situação).");

                continue;
            }

            if (! $current && $password === '' && ! $sendWelcome) {
                $result->warn($line, 'Sem senha e sem e-mail de boas-vindas: a pessoa terá de usar “Esqueci minha senha” para entrar.');
            }
            if ($current && $password !== '') {
                $result->warn($line, 'A senha de usuários que já existem nunca é alterada pela importação.');
            }

            $plan[] = compact('line', 'email', 'current', 'role', 'active', 'password', 'sector', 'd');
        }

        if ($result->failed()) {
            return $result;
        }

        $welcome = [];

        DB::transaction(function () use ($plan, $addToDirectory, $sendWelcome, $result, &$welcome) {
            foreach ($plan as ['email' => $email, 'current' => $current, 'role' => $role, 'active' => $active, 'password' => $password, 'sector' => $sector, 'd' => $d]) {
                $data = [
                    'name' => $d['nome'],
                    'sector_id' => $sector?->id,
                    'role' => $role ?? Role::Usuario,
                    'active' => $active ?? true,
                ];

                if ($current) {
                    // Em quem já existe, só altera o que veio preenchido na planilha.
                    if (($d['perfil'] ?? '') === '') {
                        unset($data['role']);
                    }
                    if (($d['ativo'] ?? '') === '') {
                        unset($data['active']);
                    }
                    if ($data['sector_id'] === null) {
                        unset($data['sector_id']);
                    }
                    $current->update($data);
                    $user = $current;
                    $result->updated++;
                } else {
                    $user = User::create($data + [
                        'email' => $email,
                        'password' => $password !== '' ? $password : Str::password(32), // senha aleatória até a pessoa criar a dela
                    ]);
                    $result->created++;

                    if ($password === '' && $sendWelcome && $user->active) {
                        $welcome[] = $user;
                    }
                }

                if ($addToDirectory) {
                    $this->syncEmployee($user);
                }
            }
        });

        // Depois de gravar: gera o link de cada pessoa e põe o e-mail na fila.
        foreach ($welcome as $user) {
            $user->notify(new WelcomeNotification(Password::broker()->createToken($user)));
        }

        return $result;
    }

    /** Cria (ou vincula) a ficha no diretório de funcionários. */
    private function syncEmployee(User $user): void
    {
        $employee = Employee::where('user_id', $user->id)->first()
            ?? Employee::whereRaw('LOWER(email) = ?', [Str::lower($user->email)])->whereNull('user_id')->first();

        if ($employee) {
            $employee->update(['user_id' => $user->id, 'sector_id' => $employee->sector_id ?? $user->sector_id]);

            return;
        }

        Employee::create([
            'name' => $user->name,
            'email' => $user->email,
            'sector_id' => $user->sector_id,
            'user_id' => $user->id,
            'active' => $user->active,
        ]);
    }

    /** @return Role|null|false  null = vazio (padrão), false = inválido */
    private function parseRole(string $value): Role|null|false
    {
        $v = SpreadsheetReader::normalize($value);

        return match (true) {
            $v === '' => null,
            in_array($v, ['usuario', 'user', 'colaborador', 'funcionario', 'comum'], true) => Role::Usuario,
            in_array($v, ['admin', 'administrador', 'adm'], true) => Role::Admin,
            default => false,
        };
    }

    /** @return bool|null  null = inválido; vazio conta como "sim" */
    private function parseBool(string $value): ?bool
    {
        $v = SpreadsheetReader::normalize($value);

        return match (true) {
            in_array($v, ['', 'sim', 's', 'yes', 'y', '1', 'true', 'ativo', 'ativa', 'x'], true) => true,
            in_array($v, ['nao', 'n', 'no', '0', 'false', 'inativo', 'inativa'], true) => false,
            default => null,
        };
    }
}
