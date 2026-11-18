<?php

namespace App\Enums;

enum TicketStatus: string
{
    case AguardandoAprovacao = 'aguardando_aprovacao';
    case Aberto = 'aberto';
    case EmAndamento = 'em_andamento';
    case AguardandoUsuario = 'aguardando_usuario';
    case Resolvido = 'resolvido';
    case Fechado = 'fechado';
    case Recusado = 'recusado';

    public function label(): string
    {
        return match ($this) {
            self::AguardandoAprovacao => 'Aguardando aprovação',
            self::Aberto => 'Aberto',
            self::EmAndamento => 'Em andamento',
            self::AguardandoUsuario => 'Aguardando usuário',
            self::Resolvido => 'Resolvido',
            self::Fechado => 'Fechado',
            self::Recusado => 'Recusado',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::AguardandoAprovacao => 'bg-yellow-100 text-yellow-800',
            self::Aberto => 'bg-blue-100 text-blue-800',
            self::EmAndamento => 'bg-amber-100 text-amber-800',
            self::AguardandoUsuario => 'bg-purple-100 text-purple-800',
            self::Resolvido => 'bg-green-100 text-green-800',
            self::Fechado => 'bg-gray-200 text-gray-700',
            self::Recusado => 'bg-red-100 text-red-800',
        };
    }

    /** Chamado na fila da TI (conta para SLA e filas). */
    public function isActive(): bool
    {
        return in_array($this, self::active(), true);
    }

    /** Encerrado de vez: não recebe mais respostas. */
    public function isFinal(): bool
    {
        return in_array($this, [self::Fechado, self::Recusado], true);
    }

    /** @return list<self> */
    public static function active(): array
    {
        return [self::Aberto, self::EmAndamento, self::AguardandoUsuario];
    }

    /**
     * "Em aberto" do ponto de vista de quem pediu: inclui o que espera aprovação.
     *
     * @return list<self>
     */
    public static function pending(): array
    {
        return [self::AguardandoAprovacao, ...self::active()];
    }

    /**
     * Status que a equipe pode escolher no painel "Gerenciar" (aprovação tem tela própria).
     *
     * @return list<self>
     */
    public static function manageable(): array
    {
        return [self::Aberto, self::EmAndamento, self::AguardandoUsuario, self::Resolvido, self::Fechado];
    }
}
