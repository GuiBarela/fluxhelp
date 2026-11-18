<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Category;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TicketEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function kindSentTo(User $user): array
    {
        return Notification::sent($user, TicketNotification::class)->pluck('kind')->all();
    }

    public function test_opening_ticket_confirms_to_requester_and_alerts_staff(): void
    {
        $user = User::factory()->create();
        $tech = User::factory()->tecnico()->create();

        $this->actingAs($user)->post('/chamados', [
            'title' => 'PC não liga', 'description' => 'Apertei o botão e nada.',
            'category_id' => Category::factory()->create()->id, 'priority' => 'alta',
        ]);

        $this->assertSame(['aberto'], $this->kindSentTo($user));
        $this->assertSame(['novo'], $this->kindSentTo($tech));

        Notification::assertSentTo($user, TicketNotification::class, fn ($n) => $n->message === 'Apertei o botão e nada.');
    }

    public function test_staff_reply_emails_full_message_to_requester(): void
    {
        $user = User::factory()->create();
        $tech = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $user->id]);

        $this->actingAs($tech)->post(route('tickets.replies.store', $ticket), ['body' => "Linha 1\nLinha 2 com detalhes"]);

        Notification::assertSentTo($user, TicketNotification::class, fn ($n) => $n->kind === 'resposta' && $n->message === "Linha 1\nLinha 2 com detalhes");
        Notification::assertSentTimes(TicketNotification::class, 1); // um único e-mail, mesmo mudando para "Em andamento"
    }

    public function test_resolving_with_reply_sends_single_resolved_email(): void
    {
        $user = User::factory()->create();
        $tech = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $user->id, 'assignee_id' => $tech->id]);

        $this->actingAs($tech)->post(route('tickets.replies.store', $ticket), ['body' => 'Troquei o cabo.', 'status' => 'resolvido']);

        $this->assertSame(['resolvido'], $this->kindSentTo($user));
        Notification::assertSentTo($user, TicketNotification::class, fn ($n) => $n->message === 'Troquei o cabo.');
    }

    public function test_resolving_from_manage_panel_sends_resolved_email(): void
    {
        $user = User::factory()->create();
        $tech = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $user->id, 'priority' => 'media']);

        $this->actingAs($tech)->patch(route('tickets.update', $ticket), ['status' => 'resolvido', 'priority' => 'media']);

        $this->assertSame(['resolvido'], $this->kindSentTo($user));
    }

    public function test_internal_note_never_reaches_requester_and_cannot_be_answered_by_email(): void
    {
        $user = User::factory()->create();
        $tech = User::factory()->tecnico()->create();
        $other = User::factory()->tecnico()->create();
        $outsider = User::factory()->tecnico()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $user->id, 'assignee_id' => $other->id]);

        $this->actingAs($tech)->post(route('tickets.replies.store', $ticket), ['body' => 'Segredo', 'is_internal' => '1']);

        $this->assertSame([], $this->kindSentTo($user));
        Notification::assertSentTo($other, TicketNotification::class, fn ($n) => $n->kind === 'nota' && $n->allowEmailReply === false);
        Notification::assertNotSentTo($outsider, TicketNotification::class); // não participa do chamado
    }

    public function test_email_layout_with_replies_enabled(): void
    {
        config([
            'helpdesk.inbound.enabled' => true,
            'helpdesk.inbound.address' => 'chamados@empresa.test',
        ]);
        Setting::put('marca.produto', 'Central de TI');

        $user = User::factory()->create(['name' => 'Maria Souza']);
        $ticket = Ticket::factory()->create(['requester_id' => $user->id, 'title' => 'Impressora']);

        $mail = (new TicketNotification($ticket, 'resolvido', 'Solucionado', 'Intro', "Troquei o toner.\n<b>ok</b>", 'Ana'))->toMail($user);

        $this->assertSame("[Chamado {$ticket->number}] Impressora", $mail->subject);
        $this->assertSame([['chamados@empresa.test', 'Central de TI — Chamados']], $mail->replyTo);

        $html = (string) $mail->render();
        $this->assertStringContainsString(TicketNotification::REPLY_MARKER, $html);
        $this->assertStringContainsString('Olá, Maria!', $html);
        $this->assertStringContainsString('Troquei o toner.<br>', $html);
        $this->assertStringContainsString('&lt;b&gt;ok&lt;/b&gt;', $html); // HTML do usuário é escapado
        $this->assertStringContainsString('Confirmar solução no painel', $html);
        $this->assertStringContainsString('Central de TI', $html); // nome da marca no cabeçalho
    }

    public function test_email_layout_without_replies_enabled_has_no_reply_to(): void
    {
        config(['helpdesk.inbound.enabled' => false]);

        $user = User::factory()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $user->id]);

        $mail = (new TicketNotification($ticket, 'resposta', 'Resposta', null, 'Oi', 'Ana'))->toMail($user);

        $this->assertSame([], $mail->replyTo);
        $this->assertStringNotContainsString(TicketNotification::REPLY_MARKER, (string) $mail->render());
    }

    public function test_requester_confirming_after_resolved_email_flow(): void
    {
        $user = User::factory()->create();
        $ticket = Ticket::factory()->status(TicketStatus::Resolvido)->create(['requester_id' => $user->id]);

        $this->actingAs($user)->post(route('tickets.close', $ticket))->assertRedirect();
        $this->assertSame(TicketStatus::Fechado, $ticket->fresh()->status);
    }
}
