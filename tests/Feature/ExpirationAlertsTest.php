<?php

namespace Tests\Feature;

use App\Enums\AssetType;
use App\Models\Asset;
use App\Models\Domain;
use App\Models\User;
use App\Notifications\ExpirationDigestNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ExpirationAlertsTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_get_items_that_hit_a_reminder_milestone(): void
    {
        Notification::fake();
        $this->travelTo('2026-11-18 08:00');
        $tech = User::factory()->tecnico()->create();
        $user = User::factory()->create();

        Domain::create(['name' => 'empresa.com.br', 'expires_at' => '2026-12-18', 'ssl_expires_at' => '2026-11-25']); // 30 e 7 dias
        Domain::create(['name' => 'outro.com.br', 'expires_at' => '2026-12-01']);                                     // 13 dias: fora dos marcos
        Asset::create(['tag' => 'PAT-1', 'name' => 'Notebook', 'type' => AssetType::cases()[0], 'warranty_until' => '2026-11-18']); // hoje

        $this->artisan('inventario:alertas-vencimento')->assertSuccessful();

        Notification::assertSentTo($tech, ExpirationDigestNotification::class, function ($n) {
            $this->assertSame([0, 7, 30], array_column($n->items, 'days'));
            $this->assertSame(['Garantia', 'Certificado SSL', 'Registro do domínio'], array_column($n->items, 'what'));

            return true;
        });
        Notification::assertNotSentTo($user, ExpirationDigestNotification::class);
    }

    public function test_nothing_is_sent_when_no_item_hits_a_milestone(): void
    {
        Notification::fake();
        $this->travelTo('2026-11-18 08:00');
        User::factory()->tecnico()->create();
        Domain::create(['name' => 'empresa.com.br', 'expires_at' => '2026-11-10']); // já vencido: aparece na tela, não no e-mail

        $this->artisan('inventario:alertas-vencimento')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_digest_email_lists_each_item_with_a_link(): void
    {
        $tech = User::factory()->tecnico()->create(['name' => 'Ana Souza']);
        $mail = (new ExpirationDigestNotification([
            ['what' => 'Certificado SSL', 'name' => 'empresa.com.br', 'date' => '19/11/2026', 'days' => 1, 'url' => 'http://x/dominio'],
        ]))->toMail($tech);

        $this->assertStringContainsString('1 item', $mail->subject);
        $this->assertStringContainsString('[empresa.com.br](http://x/dominio) — **vence amanhã**', implode("\n", $mail->introLines));
    }
}
