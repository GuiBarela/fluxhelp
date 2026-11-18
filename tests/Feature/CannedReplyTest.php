<?php

namespace Tests\Feature;

use App\Models\CannedReply;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CannedReplyTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_create_update_and_delete_canned_replies(): void
    {
        $tech = User::factory()->tecnico()->create();

        $this->actingAs($tech)->post(route('canned.store'), ['title' => 'Reiniciar', 'body' => 'Olá, {nome}! Reinicie, por favor.'])
            ->assertSessionHasNoErrors();
        $reply = CannedReply::sole();
        $this->assertSame($tech->id, $reply->updated_by);

        $this->actingAs($tech)->put(route('canned.update', $reply), ['title' => 'Reiniciar o PC', 'body' => 'Novo texto'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Reiniciar o PC', $reply->fresh()->title);

        $this->actingAs($tech)->delete(route('canned.destroy', $reply))->assertRedirect();
        $this->assertModelMissing($reply);
    }

    public function test_title_must_be_unique(): void
    {
        $tech = User::factory()->tecnico()->create();
        CannedReply::factory()->create(['title' => 'Reiniciar']);

        $this->actingAs($tech)->post(route('canned.store'), ['title' => 'Reiniciar', 'body' => 'x'])
            ->assertSessionHasErrors('title');
    }

    public function test_regular_users_cannot_manage_or_see_canned_replies(): void
    {
        $user = User::factory()->create();
        $reply = CannedReply::factory()->create(['title' => 'Segredo da TI']);
        $ticket = Ticket::factory()->create(['requester_id' => $user->id]);

        $this->actingAs($user)->get(route('canned.index'))->assertForbidden();
        $this->actingAs($user)->post(route('canned.store'), ['title' => 'a', 'body' => 'b'])->assertForbidden();
        $this->actingAs($user)->delete(route('canned.destroy', $reply))->assertForbidden();
        $this->actingAs($user)->get(route('tickets.show', $ticket))->assertOk()->assertDontSee('Segredo da TI');
    }

    public function test_ticket_page_offers_canned_replies_to_staff(): void
    {
        $tech = User::factory()->tecnico()->create();
        CannedReply::factory()->create(['title' => 'Reiniciar e testar']);
        $ticket = Ticket::factory()->create();

        $this->actingAs($tech)->get(route('tickets.show', $ticket))
            ->assertOk()
            ->assertSee('Inserir resposta pronta')
            ->assertSee('Reiniciar e testar');
    }
}
