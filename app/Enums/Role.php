<?php

namespace App\Enums;

/**
 * Perfil da conta. O que cada pessoa acessa vem do SETOR dela (Admin → Setores), exceto:
 *  - Administrador (diretoria): acesso a tudo, inclusive usuários e setores — menos o que é só do superadministrador;
 *  - Superadministrador (TI): acesso total, inclusive Celulares, Auditoria e configurações de atendimento.
 *    Só um superadministrador cria ou altera outro superadministrador.
 */
enum Role: string
{
    case Usuario = 'usuario';
    case Admin = 'admin';
    case SuperAdmin = 'superadmin';

    public function label(): string
    {
        return match ($this) {
            self::Usuario => 'Usuário',
            self::Admin => 'Administrador',
            self::SuperAdmin => 'Superadministrador',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Usuario => 'Acessa o que o setor dele libera.',
            self::Admin => 'Acesso a tudo, inclusive usuários e setores — menos Celulares, Auditoria e configurações de atendimento da TI.',
            self::SuperAdmin => 'Acesso total, inclusive Celulares, Auditoria e configurações de atendimento. Só outro superadministrador altera esta conta.',
        };
    }

    /** Administrador ou superadministrador. */
    public function isAdminLevel(): bool
    {
        return $this === self::Admin || $this === self::SuperAdmin;
    }

    /** @return list<string> valores gravados no banco para "é administrador" */
    public static function adminValues(): array
    {
        return [self::Admin->value, self::SuperAdmin->value];
    }

    /**
     * Perfis que esta pessoa pode dar a alguém.
     *
     * @return list<self>
     */
    public static function assignableBy(?self $actor): array
    {
        return $actor === self::SuperAdmin ? self::cases() : [self::Usuario, self::Admin];
    }
}
