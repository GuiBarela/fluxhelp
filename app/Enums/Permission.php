<?php

namespace App\Enums;

/**
 * Rotinas que podem ser liberadas ou retiradas por setor (Admin → Setores).
 * O valor é a chave gravada no banco e o nome do Gate (ex.: @can('cofre')).
 * Administradores têm todas; Usuários e Setores continuam só com eles.
 */
enum Permission: string
{
    case TicketsOpen = 'chamados.abrir';
    case RoomsBook = 'salas.reservar';
    case EmployeesView = 'funcionarios.ver';

    case TicketsAttend = 'chamados.atender';
    case Inventory = 'inventario';
    case Infrastructure = 'infraestrutura';
    case Vault = 'cofre';

    case EmployeesManage = 'funcionarios.editar';
    case RoomsManage = 'salas.cadastrar';
    case TicketCategories = 'chamados.categorias';
    case Reports = 'relatorios';
    case ServiceSettings = 'atendimento.configurar';

    public function label(): string
    {
        return match ($this) {
            self::TicketsOpen => 'Abrir chamados',
            self::RoomsBook => 'Reservar salas',
            self::EmployeesView => 'Consultar funcionários',
            self::TicketsAttend => 'Atender chamados',
            self::Inventory => 'Inventário e estoque',
            self::Infrastructure => 'Servidores e domínios',
            self::Vault => 'Cofre de e-mails',
            self::EmployeesManage => 'Editar funcionários',
            self::RoomsManage => 'Cadastro de salas',
            self::TicketCategories => 'Categorias de chamado',
            self::Reports => 'Relatório de atendimento',
            self::ServiceSettings => 'Configurar atendimento',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::TicketsOpen => 'Abrir e acompanhar os próprios chamados.',
            self::RoomsBook => 'Ver a agenda e reservar salas de reunião e treinamento.',
            self::EmployeesView => 'Ver nomes, setores, e-mails e ramais.',
            self::TicketsAttend => 'Faz parte da equipe de suporte: vê todos os chamados, responde, assume, usa notas internas e respostas prontas.',
            self::Inventory => 'Ativos (patrimônio) e estoque de consumíveis.',
            self::Infrastructure => 'Servidores e domínios; recebe os alertas de vencimento.',
            self::Vault => 'Senhas de e-mail. Exige verificação em duas etapas.',
            self::EmployeesManage => 'Cadastrar, editar e desativar fichas do diretório.',
            self::RoomsManage => 'Criar, editar e excluir salas.',
            self::TicketCategories => 'Criar e editar as categorias usadas ao abrir chamados.',
            self::Reports => 'Avaliações do atendimento e prazos cumpridos.',
            self::ServiceSettings => 'Expediente e feriados do prazo, automações, catálogo de serviços e regras de atribuição.',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::TicketsOpen, self::RoomsBook, self::EmployeesView => 'Uso geral',
            self::TicketsAttend, self::Inventory, self::Infrastructure, self::Vault => 'Equipe de TI',
            default => 'Gestão',
        };
    }

    /**
     * Rotinas que vêm junto automaticamente (ex.: quem edita funcionários precisa ver a lista).
     *
     * @return list<self>
     */
    public function implies(): array
    {
        return match ($this) {
            self::EmployeesManage => [self::EmployeesView],
            self::RoomsManage => [self::RoomsBook],
            default => [],
        };
    }

    /** @return array<string, list<self>> grupo => permissões, na ordem da tela */
    public static function grouped(): array
    {
        $groups = [];
        foreach (self::cases() as $permission) {
            $groups[$permission->group()][] = $permission;
        }

        return $groups;
    }

    /**
     * O que quem não tem setor pode fazer (e o que um setor novo já vem marcado).
     *
     * @return list<self>
     */
    public static function defaults(): array
    {
        return [self::TicketsOpen, self::RoomsBook, self::EmployeesView];
    }

    /**
     * Pacote equivalente ao antigo perfil "Técnico".
     *
     * @return list<self>
     */
    public static function itTeam(): array
    {
        return [...self::defaults(), self::TicketsAttend, self::Inventory, self::Infrastructure, self::Vault];
    }
}
