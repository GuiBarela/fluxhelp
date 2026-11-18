<?php

namespace Database\Seeders;

use App\Enums\AssetStatus;
use App\Enums\AssetType;
use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Asset;
use App\Models\Booking;
use App\Models\CannedReply;
use App\Models\Category;
use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\Employee;
use App\Models\Room;
use App\Models\Sector;
use App\Models\Server;
use App\Models\StockItem;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\User;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Dados de exemplo para desenvolvimento.
     * Todos os usuários abaixo têm a senha "password".
     * NÃO rode este seeder em produção — crie o admin com `php artisan helpdesk:admin`.
     */
    public function run(): void
    {
        // Setores e o que cada um acessa (editável em Admin → Setores)
        $setores = collect([
            'TI' => Permission::itTeam(),
            'RH' => [...Permission::defaults(), Permission::EmployeesManage],
            'Financeiro' => Permission::defaults(),
            'Comercial' => Permission::defaults(),
            'Logística' => Permission::defaults(),
        ])->map(function (array $permissions, string $name) {
            $sector = Sector::create(['name' => $name]);
            $sector->syncPermissions($permissions);

            return $sector;
        });

        $admin = User::factory()->create([
            'name' => 'Administrador',
            'email' => 'admin@helpdesk.test',
            'role' => Role::Admin,
            'sector_id' => $setores['TI']->id,
        ]);

        $tecnicos = collect([
            ['name' => 'Ana Técnica', 'email' => 'ana@helpdesk.test'],
            ['name' => 'Bruno Suporte', 'email' => 'bruno@helpdesk.test'],
        ])->map(fn ($u) => User::factory()->create($u + ['sector_id' => $setores['TI']->id]));

        $usuario = User::factory()->create([
            'name' => 'Carla Usuária',
            'email' => 'usuario@helpdesk.test',
            'sector_id' => $setores['Financeiro']->id,
        ]);

        $outros = User::factory(6)->create()->each(fn (User $u) => $u->update(['sector_id' => $setores->except(['TI', 'RH'])->random()->id]));
        $solicitantes = $outros->push($usuario);
        $equipe = $tecnicos->push($admin);

        $categorias = collect(['Hardware', 'Software', 'Rede / Internet', 'Acessos e senhas', 'Impressoras', 'E-mail'])
            ->map(fn ($nome) => Category::create(['name' => $nome]));

        collect([
            'Reiniciar e testar' => 'Olá, {nome}! Pode reiniciar o computador e testar de novo? Se o problema continuar, responda aqui no chamado {chamado}.',
            'Encaminhado ao fornecedor' => 'Olá, {nome}! Encaminhamos o chamado {chamado} ao fornecedor e avisaremos assim que houver retorno.',
            'Aguardando retorno' => 'Olá, {nome}! Ainda não tivemos retorno seu. Se o problema já foi resolvido, por favor confirme para fecharmos o chamado.',
        ])->each(fn ($body, $title) => CannedReply::create(['title' => $title, 'body' => $body]));

        $exemplos = [
            'Computador não liga após queda de energia',
            'Solicito acesso à pasta compartilhada do Financeiro',
            'Impressora do 2º andar está atolando papel',
            'Outlook pedindo senha toda hora',
            'Internet lenta na sala de reuniões',
            'Instalar Power BI na minha máquina',
            'Monitor piscando',
            'Esqueci a senha do sistema ERP',
            'VPN não conecta de casa',
            'Teclado com teclas falhando',
            'Erro ao abrir planilha compartilhada',
            'Novo colaborador precisa de usuário e e-mail',
        ];

        foreach ($exemplos as $i => $titulo) {
            $status = fake()->randomElement(TicketStatus::cases());
            $priority = fake()->randomElement(TicketPriority::cases());
            $criadoEm = now()->subHours(fake()->numberBetween(1, 24 * 10));

            $ticket = Ticket::factory()->status($status)->create([
                'title' => $titulo,
                'priority' => $priority,
                'category_id' => $categorias->random()->id,
                'requester_id' => $i < 4 ? $usuario->id : $solicitantes->random()->id,
                'assignee_id' => $status === TicketStatus::Aberto ? null : $equipe->random()->id,
                'created_at' => $criadoEm,
                'updated_at' => $criadoEm,
                'due_at' => $criadoEm->copy()->addHours($priority->slaHours()),
            ]);

            $ticket->logEvent($ticket->requester, 'Chamado aberto')
                ->forceFill(['created_at' => $criadoEm, 'updated_at' => $criadoEm])->save();

            if ($ticket->assignee) {
                TicketReply::factory()->create([
                    'ticket_id' => $ticket->id,
                    'user_id' => $ticket->assignee_id,
                    'body' => 'Olá! Já estou verificando o seu chamado e retorno em breve.',
                    'created_at' => $criadoEm->copy()->addMinutes(30),
                ]);
            }
        }

        $rh = User::factory()->create([
            'name' => 'Renata RH',
            'email' => 'rh@helpdesk.test',
            'sector_id' => $setores['RH']->id,
        ]);

        $this->seedPortal($admin, $tecnicos->first(), $rh);
    }

    /** Funcionários, inventário, infraestrutura, salas e cofre. */
    private function seedPortal(User $admin, User $tecnico, User $rh): void
    {
        // --- Funcionários: um para cada conta + alguns sem login ---
        $ramal = 200;
        foreach (User::orderBy('id')->get() as $u) {
            Employee::create([
                'name' => $u->name,
                'sector_id' => $u->sector_id,
                'job_title' => match (true) {
                    $u->isAdmin() => 'Coordenador de TI',
                    $u->isStaff() => 'Analista de Suporte',
                    $u->sector?->name === 'RH' => 'Analista de RH',
                    default => fake()->randomElement(EmployeeFactory::JOB_TITLES),
                },
                'email' => $u->email,
                'phone' => fake()->numerify('(11) 9####-####'),
                'extension' => (string) $ramal++,
                'user_id' => $u->id,
            ]);
        }
        Employee::factory(8)->create()->each(fn (Employee $e) => $e->update(['sector_id' => Sector::inRandomOrder()->value('id')]));
        $funcionarios = Employee::all();

        // --- Ativos ---
        $modelos = [
            [AssetType::Notebook, 'Notebook Dell Latitude 5440', 'Dell', 'Latitude 5440', "i5-1345U / 16 GB / SSD 512 GB\nWindows 11 Pro"],
            [AssetType::Desktop, 'Desktop Lenovo ThinkCentre M70q', 'Lenovo', 'M70q', "i5-12400T / 8 GB / SSD 256 GB\nWindows 11 Pro"],
            [AssetType::Monitor, 'Monitor LG 24"', 'LG', '24MK430H', null],
            [AssetType::Impressora, 'Multifuncional HP LaserJet', 'HP', 'M428fdw', null],
            [AssetType::Celular, 'Smartphone Samsung Galaxy A54', 'Samsung', 'A54', null],
            [AssetType::Rede, 'Switch 24 portas', 'TP-Link', 'TL-SG1024', null],
        ];
        for ($i = 1; $i <= 18; $i++) {
            [$type, $name, $brand, $model, $specs] = $modelos[($i - 1) % count($modelos)];
            $status = $i <= 12 ? AssetStatus::EmUso : fake()->randomElement([AssetStatus::Estoque, AssetStatus::Manutencao, AssetStatus::Baixado]);
            $asset = Asset::create([
                'tag' => sprintf('PAT-%04d', $i),
                'name' => $name, 'type' => $type, 'brand' => $brand, 'model' => $model, 'specs' => $specs,
                'status' => $status,
                'serial_number' => strtoupper(fake()->bothify('??#####??')),
                'employee_id' => $status === AssetStatus::EmUso ? $funcionarios->random()->id : null,
                'location' => fake()->randomElement(['Matriz - 1º andar', 'Matriz - 2º andar', 'Filial Centro', 'Almoxarifado TI']),
                'purchase_date' => $compra = now()->subMonths(fake()->numberBetween(2, 48))->startOfDay(),
                'purchase_value' => fake()->randomFloat(2, 400, 7500),
                'warranty_until' => $compra->copy()->addYears(fake()->randomElement([1, 2, 3])),
            ]);
            $asset->logEvent($tecnico, 'Ativo cadastrado');
        }

        // --- Estoque ---
        foreach ([
            ['Toner HP 58A', 'Impressão', 'un', 3, 2],
            ['Mouse USB', 'Periféricos', 'un', 12, 5],
            ['Teclado USB ABNT2', 'Periféricos', 'un', 4, 5],
            ['Cabo de rede Cat6 (2 m)', 'Rede', 'un', 30, 10],
            ['Cabo HDMI 1,5 m', 'Vídeo', 'un', 6, 3],
            ['Headset USB', 'Periféricos', 'un', 1, 3],
            ['Papel A4', 'Impressão', 'cx', 8, 4],
        ] as [$nome, $cat, $un, $qtd, $min]) {
            $item = StockItem::create(['name' => $nome, 'category' => $cat, 'unit' => $un, 'min_quantity' => $min, 'location' => 'Almoxarifado TI']);
            $item->movements()->create(['user_id' => $tecnico->id, 'type' => 'entrada', 'quantity' => $qtd, 'reason' => 'Saldo inicial']);
            $item->forceFill(['quantity' => $qtd])->save();
        }

        // --- Servidores e domínios ---
        foreach ([
            ['SRV-DC01', '192.168.0.10', 'Windows Server 2022', 'Controlador de domínio, DNS, DHCP', 'vm', 'online', 'Host Hyper-V 01'],
            ['SRV-DC02', '192.168.0.11', 'Windows Server 2022', 'Controlador de domínio (réplica), DNS', 'vm', 'online', 'Host Hyper-V 02'],
            ['SRV-FILES', '192.168.0.20', 'Windows Server 2019', 'Servidor de arquivos, impressão', 'vm', 'online', 'Host Hyper-V 01'],
            ['SRV-ERP', '192.168.0.30', 'Ubuntu Server 24.04', 'ERP, PostgreSQL', 'vm', 'manutencao', 'Host Hyper-V 02'],
            ['HV-01', '192.168.0.2', 'Windows Server 2022 Datacenter', 'Host Hyper-V', 'fisico', 'online', 'Rack 1 - U10'],
        ] as [$host, $ip, $os, $roles, $kind, $status, $loc]) {
            Server::create([
                'hostname' => $host, 'ip_address' => $ip, 'operating_system' => $os, 'roles' => $roles,
                'domain' => 'empresa.local', 'kind' => $kind, 'status' => $status, 'location' => $loc,
            ]);
        }
        Domain::create(['name' => 'empresa.local', 'kind' => 'interno', 'dns_provider' => 'SRV-DC01 / SRV-DC02', 'notes' => 'Nível funcional 2016.']);
        Domain::create(['name' => 'empresa.com.br', 'kind' => 'externo', 'registrar' => 'Registro.br', 'dns_provider' => 'Cloudflare', 'expires_at' => now()->addDays(20), 'ssl_expires_at' => now()->addMonths(5), 'notes' => 'MX apontando para Microsoft 365.']);
        Domain::create(['name' => 'lojaempresa.com.br', 'kind' => 'externo', 'registrar' => 'Registro.br', 'dns_provider' => 'Registro.br', 'expires_at' => now()->addYear(), 'ssl_expires_at' => now()->subDays(3)]);

        // --- Salas e reservas ---
        $salas = collect([
            ['Sala Azul', 'reuniao', 8, '1º andar', 'TV 55", videoconferência'],
            ['Sala Verde', 'reuniao', 4, '2º andar', 'TV 43"'],
            ['Auditório', 'treinamento', 40, 'Térreo', 'Projetor, som, microfones'],
            ['Laboratório', 'treinamento', 16, '2º andar', '16 computadores, projetor'],
        ])->map(fn ($s) => Room::create(array_combine(['name', 'kind', 'capacity', 'location', 'resources'], $s)));

        $pessoas = User::all();
        foreach ([0, 1, 2] as $dia) {
            foreach ([[9, 10], [11, 12], [14, 16]] as $j => [$ini, $fim]) {
                $sala = $salas[($dia + $j) % $salas->count()];
                Booking::create([
                    'room_id' => $sala->id,
                    'user_id' => $pessoas->random()->id,
                    'title' => fake()->randomElement(['Reunião comercial', 'Alinhamento semanal', 'Treinamento ERP', 'Entrevista', 'Integração de novos colaboradores']),
                    'starts_at' => today()->addDays($dia)->setTime($ini, 0),
                    'ends_at' => today()->addDays($dia)->setTime($fim, 0),
                ]);
            }
        }

        // --- Cofre (senhas fictícias de exemplo) ---
        foreach ($funcionarios->take(8) as $f) {
            EmailAccount::create([
                'employee_id' => $f->id,
                'email' => $f->email,
                'password' => fake()->password(12, 16),
                'provider' => 'Microsoft 365',
                'password_changed_at' => now()->subDays(fake()->numberBetween(1, 200)),
                'updated_by' => $admin->id,
            ]);
        }
    }
}
