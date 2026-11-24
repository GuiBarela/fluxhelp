<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\User;
use App\Notifications\TicketNotification;
use App\Services\InboundEmail\InboundEmailProcessor;
use App\Services\InboundEmail\InboundMessage;
use App\Services\InboundEmail\ReplyParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InboundEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
    }

    private function email(Ticket $ticket, string $from, string $text, array $overrides = []): InboundMessage
    {
        return new InboundMessage(...array_merge([
            'messageId' => 'msg-'.uniqid().'@mail.test',
            'fromEmail' => $from,
            'fromName' => null,
            'subject' => "RE: [Chamado {$ticket->number}] {$ticket->title}",
            'text' => $text,
            'references' => [],
        ], $overrides));
    }

    private function process(InboundMessage $email): array
    {
        return app(InboundEmailProcessor::class)->process($email);
    }

    // ---- Limpeza do texto da resposta -------------------------------------

    public function test_parser_cuts_gmail_quote(): void
    {
        $text = "Ainda não funcionou.\nSegue o print.\n\nEm seg., 17 de nov. de 2026 às 10:00, Fluxhelp <\nchamados@empresa.test> escreveu:\n> Olá, Maria!\n> resposta antiga";

        $this->assertSame("Ainda não funcionou.\nSegue o print.", (new ReplyParser)->extract($text));
    }

    public function test_parser_cuts_outlook_header_block_and_signature(): void
    {
        $text = "Pode fechar, obrigado!\n\nEnviado do meu iPhone\n\nDe: Fluxhelp <chamados@empresa.test>\nEnviado: segunda-feira, 17 de novembro de 2026 10:00\nPara: Maria\nAssunto: RE: [Chamado #00042]\n\nTexto antigo";

        $this->assertSame('Pode fechar, obrigado!', (new ReplyParser)->extract($text));
    }

    public function test_parser_cuts_at_our_reply_marker_and_reads_html(): void
    {
        $html = '<div>Resolvido aqui <b>também</b>.</div><div>'.TicketNotification::REPLY_MARKER.'</div><p>Olá...</p>';

        $this->assertSame('Resolvido aqui também.', (new ReplyParser)->extract(null, $html));
    }

    // ---- Registro no chamado -------------------------------------------------

    public function test_requester_email_reply_is_registered_and_reopens_resolved_ticket(): void
    {
        $user = User::factory()->create(['email' => 'maria@empresa.test']);
        $tech = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->status(TicketStatus::Resolvido)->create(['requester_id' => $user->id, 'assignee_id' => $tech->id]);

        $result = $this->process($this->email($ticket, 'MARIA@empresa.test', "Voltou a dar erro.\n\nEm seg., 17 de nov. de 2026, Painel escreveu:\n> antigo"));

        $this->assertSame('registrado', $result['status']);
        $reply = TicketReply::firstOrFail();
        $this->assertSame('Voltou a dar erro.', $reply->body);
        $this->assertSame('email', $reply->via);
        $this->assertFalse($reply->is_internal);
        $this->assertSame(TicketStatus::EmAndamento, $ticket->fresh()->status);
        Notification::assertSentTo($tech, TicketNotification::class, fn ($n) => $n->kind === 'resposta');
    }

    public function test_ticket_found_by_references_header_even_with_changed_subject(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $user->id]);

        $email = $this->email($ticket, $user->email, 'Oi', [
            'subject' => 'Assunto totalmente diferente',
            'references' => ['chamado-'.$ticket->id.'.abc123@fluxhelp'],
        ]);

        $this->assertSame('registrado', $this->process($email)['status']);
    }

    public function test_same_email_is_not_registered_twice(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $user->id]);
        $email = $this->email($ticket, $user->email, 'Oi', ['messageId' => 'fixo@mail.test']);

        $this->process($email);
        $second = $this->process($email);

        $this->assertSame('ignorado', $second['status']);
        $this->assertSame(1, TicketReply::count());
    }

    public function test_strangers_auto_replies_and_closed_tickets_are_ignored(): void
    {
        // Com "abrir chamado com e-mails novos" desligado (ligado, ver EmailTicketsAndLgpdTest).
        Setting::put('inbound.criar_chamados', false);
        $user = User::factory()->create();
        $stranger = User::factory()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $user->id]);
        $closed = Ticket::factory()->status(TicketStatus::Fechado)->create(['requester_id' => $user->id]);

        $this->assertSame('ignorado', $this->process($this->email($ticket, $stranger->email, 'Oi'))['status']);
        $this->assertSame('ignorado', $this->process($this->email($ticket, 'ninguem@fora.com', 'Oi'))['status']);
        $this->assertSame('ignorado', $this->process($this->email($ticket, $user->email, 'Estou de férias', ['isAutoReply' => true]))['status']);
        $this->assertSame('ignorado', $this->process($this->email($closed, $user->email, 'Oi'))['status']);
        $this->assertSame('ignorado', $this->process($this->email($ticket, $user->email, 'Oi', ['subject' => 'Sem número']))['status']);
        $this->assertSame('ignorado', $this->process($this->email($ticket, $user->email, 'Cópia do painel', ['sentBySystem' => true]))['status']);

        $this->assertSame(0, TicketReply::count());
    }

    public function test_staff_can_answer_by_email_and_it_is_always_public(): void
    {
        $user = User::factory()->create();
        $tech = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $user->id]);

        $this->assertSame('registrado', $this->process($this->email($ticket, $tech->email, 'Já estou indo aí.'))['status']);

        $this->assertFalse(TicketReply::firstOrFail()->is_internal);
        $this->assertSame($tech->id, $ticket->fresh()->assignee_id);
        Notification::assertSentTo($user, TicketNotification::class);
    }

    public function test_email_attachments_follow_the_same_rules(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $user->id]);

        $this->process($this->email($ticket, $user->email, 'Segue o print', ['attachments' => [
            ['name' => 'erro.png', 'content' => 'PNGDATA', 'mime' => 'image/png'],
            ['name' => 'virus.exe', 'content' => 'MZ', 'mime' => 'application/x-msdownload'],
        ]]));

        $attachments = $ticket->attachments()->get();
        $this->assertSame(['erro.png'], $attachments->pluck('original_name')->all());
        Storage::disk('local')->assertExists($attachments->first()->path);
    }
}
