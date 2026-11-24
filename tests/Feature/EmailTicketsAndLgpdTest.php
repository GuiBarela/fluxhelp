<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\TicketStatus;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Employee;
use App\Models\EmployeeProcess;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketNotification;
use App\Services\InboundEmail\InboundEmailProcessor;
use App\Services\InboundEmail\InboundMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Chamado aberto por e-mail e anonimização (LGPD) depois do desligamento. */
class EmailTicketsAndLgpdTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
    }

    private function process(array $overrides): array
    {
        return app(InboundEmailProcessor::class)->process(new InboundMessage(...array_merge([
            'messageId' => 'novo-'.uniqid().'@mail.test',
            'fromEmail' => 'maria@empresa.test',
            'fromName' => 'Maria',
            'subject' => 'Impressora não imprime',
            'text' => "A impressora do 2º andar parou.\n\nAtt,\nMaria",
        ], $overrides)));
    }

    // ---- Chamado por e-mail ---------------------------------------------

    public function test_new_email_opens_a_ticket_for_the_sender(): void
    {
        $maria = User::factory()->create(['email' => 'maria@empresa.test']);
        $category = Category::factory()->create(['name' => 'Impressoras']);
        Setting::put('inbound.categoria', $category->id);

        $result = $this->process([
            'subject' => 'ENC: RE: Impressora não imprime',
            'attachments' => [['name' => 'erro.png', 'content' => 'PNGDATA', 'mime' => 'image/png']],
        ]);

        $this->assertSame('criado', $result['status']);
        $ticket = $result['ticket']->fresh();
        $this->assertSame($maria->id, $ticket->requester_id);
        $this->assertSame('Impressora não imprime', $ticket->title);
        $this->assertStringContainsString('A impressora do 2º andar parou.', $ticket->description);
        $this->assertSame($category->id, $ticket->category_id);
        $this->assertSame(1, $ticket->attachments()->count());
        $this->assertTrue($ticket->events()->where('description', 'Aberto por e-mail')->exists());

        // Confirmação para quem mandou
        Notification::assertSentTo($maria, TicketNotification::class, fn ($n) => $n->kind === 'aberto' && $n->ticket->is($ticket));

        // O mesmo e-mail lido de novo não abre outro chamado
        $this->assertSame('ignorado', app(InboundEmailProcessor::class)->process(new InboundMessage(
            messageId: $ticket->source_message_id, fromEmail: 'maria@empresa.test', fromName: null, subject: 'x', text: 'x',
        ))['status']);
        $this->assertSame(1, Ticket::count());
    }

    public function test_outsiders_and_people_without_permission_do_not_open_tickets(): void
    {
        User::factory()->create(['email' => 'inativo@empresa.test', 'active' => false]);
        User::factory()->withPermissions([Permission::RoomsBook])->create(['email' => 'sala@empresa.test']);

        $this->assertSame('ignorado', $this->process(['fromEmail' => 'spam@fora.com'])['status']);
        $this->assertSame('ignorado', $this->process(['fromEmail' => 'inativo@empresa.test'])['status']);
        $this->assertSame('ignorado', $this->process(['fromEmail' => 'sala@empresa.test'])['status']);
        $this->assertSame('ignorado', $this->process(['fromEmail' => 'maria@empresa.test', 'isAutoReply' => true])['status']);
        $this->assertSame(0, Ticket::count());
    }

    public function test_reply_to_a_closed_ticket_opens_a_new_one_citing_it(): void
    {
        $maria = User::factory()->create(['email' => 'maria@empresa.test']);
        $old = Ticket::factory()->status(TicketStatus::Fechado)->create(['requester_id' => $maria->id, 'title' => 'VPN']);

        $result = $this->process(['subject' => "RE: [Chamado {$old->number}] VPN", 'text' => 'Voltou a cair.']);

        $this->assertSame('criado', $result['status']);
        $this->assertSame('VPN', $result['ticket']->title);
        $this->assertStringContainsString($old->number, $result['ticket']->description);
        $this->assertSame(TicketStatus::Fechado, $old->fresh()->status);

        // Outra pessoa respondendo o chamado fechado de Maria: ignorado
        User::factory()->create(['email' => 'outro@empresa.test']);
        $this->assertSame('ignorado', $this->process(['fromEmail' => 'outro@empresa.test', 'subject' => "RE: [Chamado {$old->number}] VPN"])['status']);
    }

    public function test_option_can_be_turned_off_in_the_settings(): void
    {
        $admin = User::factory()->superAdmin()->create();
        User::factory()->create(['email' => 'maria@empresa.test']);

        $this->actingAs($admin)->get(route('admin.service-settings.index'))->assertOk()->assertSee('Chamados por e-mail');
        $this->actingAs($admin)->put(route('admin.service-settings.update'), [
            'dias' => [1, 2, 3, 4, 5], 'inicio' => '08:00', 'fim' => '18:00', 'aviso_minutos' => 60, 'fechar_apos_dias' => 3,
            'inbound_criar_chamados' => '0',
        ])->assertSessionHasNoErrors();

        $this->assertSame('ignorado', $this->process([])['status']);
    }

    // ---- LGPD -------------------------------------------------------------

    private function finishedOffboarding(bool $withAccount = true): EmployeeProcess
    {
        $user = $withAccount ? User::factory()->create(['name' => 'João Saída', 'email' => 'joao@empresa.test']) : null;
        $employee = Employee::factory()->create([
            'name' => 'João Saída', 'email' => 'joao@empresa.test', 'phone' => '11999998888', 'extension' => '2101', 'job_title' => 'Analista', 'user_id' => $user?->id,
        ]);
        $ticket = Ticket::factory()->create(['title' => 'Desligamento: João Saída (20/11/2026)', 'description' => 'João Saída sai em 20/11.']);

        return EmployeeProcess::create([
            'type' => 'desligamento', 'person_name' => 'João Saída', 'employee_id' => $employee->id, 'effective_date' => '2026-11-20',
            'status' => 'concluido', 'completed_at' => now(), 'ticket_id' => $ticket->id, 'notes' => 'Repassar e-mails para a Ana',
        ]);
    }

    public function test_admin_anonymizes_personal_data_after_offboarding(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $process = $this->finishedOffboarding();
        $account = $process->employee->user;
        $requested = Ticket::factory()->create(['requester_id' => $account->id]);

        $this->actingAs($admin)->get(route('employee-processes.show', $process))->assertSee('LGPD: anonimizar');
        $this->actingAs($admin)->post(route('employee-processes.anonymize', $process), ['confirmacao' => 'errado'])->assertSessionHasErrors('confirmacao');

        $this->actingAs($admin)->post(route('employee-processes.anonymize', $process), ['confirmacao' => 'ANONIMIZAR', 'conta' => '1'])
            ->assertSessionHasNoErrors();

        $employee = $process->employee->fresh();
        $this->assertSame('Ex-funcionário #'.$employee->id, $employee->name);
        $this->assertNull($employee->email);
        $this->assertNull($employee->phone);
        $this->assertNull($employee->extension);
        $this->assertFalse($employee->active);

        $account->refresh();
        $this->assertSame('Ex-usuário #'.$account->id, $account->name);
        $this->assertStringEndsWith('@anonimizado.invalid', $account->email);
        $this->assertFalse($account->active);
        $this->assertSame($account->id, $requested->fresh()->requester_id); // histórico de chamados mantido

        $process->refresh();
        $this->assertNotNull($process->anonymized_at);
        $this->assertNull($process->notes);
        $this->assertStringNotContainsString('João', $process->ticket->title.$process->ticket->description);

        // A auditoria guarda que foi feito, mas não o nome antigo
        $this->assertTrue(AuditLog::where('event', 'anonimizado')->where('user_id', $admin->id)->exists());
        $this->assertStringNotContainsString('11999998888', json_encode(AuditLog::all()));
        $this->assertSame(0, AuditLog::where('event', 'alterado')->where('subject_type', 'Usuário')->where('subject_id', $account->id)->count());

        // Não anonimiza duas vezes
        $this->actingAs($admin)->post(route('employee-processes.anonymize', $process), ['confirmacao' => 'ANONIMIZAR'])->assertForbidden();
    }

    public function test_only_admins_and_only_finished_offboardings(): void
    {
        $process = $this->finishedOffboarding(withAccount: false);
        $tech = User::factory()->tecnico()->create();

        $this->actingAs($tech)->post(route('employee-processes.anonymize', $process), ['confirmacao' => 'ANONIMIZAR'])->assertForbidden();

        $process->update(['status' => 'aberto']);
        $this->actingAs(User::factory()->superAdmin()->create())->post(route('employee-processes.anonymize', $process), ['confirmacao' => 'ANONIMIZAR'])->assertForbidden();
        $this->assertSame('João Saída', $process->employee->fresh()->name);
    }
}
