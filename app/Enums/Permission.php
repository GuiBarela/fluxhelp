<?php

namespace App\Enums;

/**
 * Rotinas que podem ser liberadas ou retiradas por setor (Admin → Setores).
 * O valor é a chave gravada no banco e o nome do Gate (ex.: @can('inventario')).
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
    case Phones = 'celulares';
    case PhoneLines = 'linhas';

    case EmployeesManage = 'funcionarios.editar';
    case RoomsManage = 'salas.cadastrar';
    case TicketCategories = 'chamados.categorias';
    case Reports = 'relatorios';
    case ServiceSettings = 'atendimento.configurar';
    case Deadlines = 'vencimentos';
    case Executive = 'diretoria';
    case Purchasing = 'compras';
    case PurchaseApprove = 'compras.aprovar';
    case Meetings = 'reunioes';
    case Announcements = 'comunicados';
    case Absences = 'ausencias';
    case Patrimony = 'patrimonio';
    case Supplies = 'estoques';
    case Reimbursements = 'reembolsos';
    case Policies = 'politicas';
    case Projects = 'projetos';
    case Fleet = 'frota';

    public function label(): string
    {
        return match ($this) {
            self::Projects => 'Projetos',
            self::Fleet => 'Frota',
            self::Patrimony => 'Patrimônio (fora da TI)',
            self::Supplies => 'Estoques de todos os setores',
            self::Reimbursements => 'Pagar reembolsos',
            self::Policies => 'Publicar políticas e documentos',
            self::Meetings => 'Reuniões e decisões',
            self::Announcements => 'Publicar comunicados',
            self::Absences => 'Lançar férias e ausências',
            self::Purchasing => 'Setor de compras',
            self::PurchaseApprove => 'Aprovar qualquer compra',
            self::Deadlines => 'Vencimentos da empresa',
            self::Executive => 'Painel da diretoria',
            self::TicketsOpen => 'Abrir chamados',
            self::RoomsBook => 'Reservar salas',
            self::EmployeesView => 'Consultar funcionários',
            self::TicketsAttend => 'Atender chamados',
            self::Inventory => 'Inventário e estoque',
            self::Infrastructure => 'Servidores e domínios',
            self::Phones => 'Celulares',
            self::PhoneLines => 'Linhas telefônicas',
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
            self::Projects => 'Cria projetos, define responsáveis e marcos e vê todos. O responsável de cada projeto atualiza o andamento do seu.',
            self::Fleet => 'Veículos da empresa: motorista, km, revisões, seguro, licenciamento e multas. Recebe os avisos de vencimento.',
            self::Patrimony => 'Móveis, eletrodomésticos, ar-condicionado e outros bens: cadastro, local, responsável e histórico.',
            self::Supplies => 'Vê e movimenta o estoque de qualquer setor (limpeza, cozinha...). Cada setor já cuida do próprio estoque sem esta rotina.',
            self::Reimbursements => 'Financeiro: vê os reembolsos aprovados e marca como pagos.',
            self::Policies => 'Publica políticas, regimento e procedimentos, cada versão com aceite de leitura, e vê quem aceitou.',
            self::Meetings => 'Registra reuniões (ata e decisões), distribui tarefas com prazo e vê todas. Quem participou ou recebeu tarefa vê as suas.',
            self::Announcements => 'Publica comunicados para todos ou para setores e acompanha quem já leu.',
            self::Absences => 'Lança férias, atestados e folgas no calendário de ausências (o motivo fica visível só para quem lança e para a diretoria).',
            self::Purchasing => 'Vê todas as solicitações de compra aprovadas e informa a situação: em cotação, comprado, aguardando entrega, entregue.',
            self::PurchaseApprove => 'Diretoria geral: aprova solicitações de compra de qualquer setor (inclusive dos setores sem diretor definido).',
            self::Deadlines => 'Aluguel, seguros, alvarás, certificados e outros documentos com validade. Recebe os avisos antes de vencer.',
            self::Executive => 'Visão geral da empresa num só lugar: atendimento, pessoas, custos e vencimentos.',
            self::TicketsOpen => 'Abrir e acompanhar os próprios chamados.',
            self::RoomsBook => 'Ver a agenda e reservar salas de reunião e treinamento.',
            self::EmployeesView => 'Ver nomes, setores, e-mails e ramais.',
            self::TicketsAttend => 'Faz parte da equipe de suporte: vê todos os chamados, responde, assume, usa notas internas e respostas prontas.',
            self::Inventory => 'Ativos (patrimônio) e estoque de consumíveis.',
            self::Infrastructure => 'Servidores e domínios; recebe os alertas de vencimento.',
            self::PhoneLines => 'Números da empresa: operadora, plano, valor mensal, chip e com quem está.',
            self::Phones => 'Celulares da empresa: linha, IMEI, conta configurada e com quem está.',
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
            self::TicketsAttend, self::Inventory, self::Infrastructure, self::Phones, self::PhoneLines => 'Equipe de TI',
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
            self::EmployeesManage, self::Absences => [self::EmployeesView],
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
     * Só o superadministrador tem (e só ele libera para um setor): celulares e configurações da TI.
     *
     * @return list<self>
     */
    public static function superAdminOnly(): array
    {
        return [self::Phones, self::ServiceSettings, self::TicketCategories];
    }

    public function isSuperAdminOnly(): bool
    {
        return in_array($this, self::superAdminOnly(), true);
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
        return [...self::defaults(), self::TicketsAttend, self::Inventory, self::Infrastructure];
    }
}
