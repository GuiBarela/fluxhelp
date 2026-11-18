<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Setores passam a ser um cadastro e definem o acesso de cada pessoa.
 *
 * Dados existentes:
 *  - cada texto de "setor" já usado em usuários e funcionários vira um setor;
 *  - quem era Técnico (sem setor) vai para "TI" e quem era RH (sem setor) vai para "RH";
 *  - cada setor recebe as rotinas que seus membros já tinham (ninguém perde nem ganha acesso
 *    por causa da migração, exceto colegas do mesmo setor de um técnico/RH);
 *  - os perfis Técnico e RH deixam de existir: viram "usuario" (o acesso agora vem do setor).
 */
return new class extends Migration
{
    private const DEFAULTS = ['chamados.abrir', 'salas.reservar', 'funcionarios.ver'];

    private const IT_TEAM = ['chamados.atender', 'inventario', 'infraestrutura', 'cofre'];

    private const HR = ['funcionarios.editar'];

    public function up(): void
    {
        Schema::create('sectors', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('sector_permissions', function (Blueprint $table) {
            $table->foreignId('sector_id')->constrained()->cascadeOnDelete();
            $table->string('permission', 50);
            $table->primary(['sector_id', 'permission']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('sector_id')->nullable()->after('role')->constrained()->nullOnDelete();
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('sector_id')->nullable()->after('name')->constrained()->nullOnDelete();
        });

        $this->moveExistingData();

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('department'));
        Schema::table('employees', function (Blueprint $table) {
            $table->dropIndex(['department']);
            $table->dropColumn('department');
        });
    }

    private function moveExistingData(): void
    {
        $sectorIds = [];   // nome em minúsculas => id
        $grants = [];      // id => [permissões]

        $sectorFor = function (?string $name) use (&$sectorIds, &$grants): ?int {
            $name = trim((string) $name);
            if ($name === '') {
                return null;
            }
            $key = Str::lower($name);
            if (! isset($sectorIds[$key])) {
                $sectorIds[$key] = DB::table('sectors')->insertGetId(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
                $grants[$sectorIds[$key]] = self::DEFAULTS;
            }

            return $sectorIds[$key];
        };

        foreach (DB::table('users')->orderBy('id')->get(['id', 'role', 'department']) as $user) {
            $name = $user->department ?: match ($user->role) {
                'tecnico' => 'TI',
                'rh' => 'RH',
                default => null,
            };
            $id = $sectorFor($name);

            if ($id) {
                DB::table('users')->where('id', $user->id)->update(['sector_id' => $id]);
                $grants[$id] = array_merge($grants[$id], match ($user->role) {
                    'tecnico' => self::IT_TEAM,
                    'rh' => self::HR,
                    default => [],
                });
            }
        }

        foreach (DB::table('employees')->orderBy('id')->get(['id', 'department']) as $employee) {
            if ($id = $sectorFor($employee->department)) {
                DB::table('employees')->where('id', $employee->id)->update(['sector_id' => $id]);
            }
        }

        foreach ($grants as $id => $permissions) {
            DB::table('sector_permissions')->insert(array_map(
                fn ($p) => ['sector_id' => $id, 'permission' => $p],
                array_values(array_unique($permissions)),
            ));
        }

        DB::table('users')->whereIn('role', ['tecnico', 'rh'])->update(['role' => 'usuario']);
    }

    /**
     * Volta o setor a ser texto. Os perfis são reconstruídos a partir das permissões do setor
     * (setor que atende chamados → Técnico; que edita funcionários → RH).
     */
    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('department')->nullable()->after('password'));
        Schema::table('employees', fn (Blueprint $table) => $table->string('department')->nullable()->index()->after('name'));

        $sectors = DB::table('sectors')->pluck('name', 'id');
        $has = fn (int $sectorId, string $permission) => DB::table('sector_permissions')
            ->where(['sector_id' => $sectorId, 'permission' => $permission])->exists();

        foreach (DB::table('users')->whereNotNull('sector_id')->get(['id', 'role', 'sector_id']) as $user) {
            $role = $user->role === 'admin' ? 'admin'
                : ($has($user->sector_id, 'chamados.atender') ? 'tecnico'
                : ($has($user->sector_id, 'funcionarios.editar') ? 'rh' : 'usuario'));
            DB::table('users')->where('id', $user->id)->update(['department' => $sectors[$user->sector_id], 'role' => $role]);
        }

        foreach (DB::table('employees')->whereNotNull('sector_id')->get(['id', 'sector_id']) as $employee) {
            DB::table('employees')->where('id', $employee->id)->update(['department' => $sectors[$employee->sector_id]]);
        }

        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('sector_id'));
        Schema::table('employees', fn (Blueprint $table) => $table->dropConstrainedForeignId('sector_id'));
        Schema::dropIfExists('sector_permissions');
        Schema::dropIfExists('sectors');
    }
};
