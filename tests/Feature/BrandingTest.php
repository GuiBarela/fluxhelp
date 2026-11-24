<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketNotification;
use App\Support\Brand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admins_can_open_and_save_the_brand_screen(): void
    {
        $this->get('/admin/marca')->assertRedirect('/login');

        foreach ([User::factory()->create(), User::factory()->tecnico()->create()] as $user) {
            $this->actingAs($user)->get('/admin/marca')->assertForbidden();
            $this->actingAs($user)->put('/admin/marca', $this->validData(['produto' => 'Invasor']))->assertForbidden();
        }

        $this->assertNull(Setting::get('marca.produto'));

        $this->actingAs(User::factory()->admin()->create())->get('/admin/marca')
            ->assertOk()->assertSee('Cor principal');
    }

    public function test_defaults_to_fluxhelp_without_saved_brand(): void
    {
        config(['app.name' => 'Fluxhelp']);

        $this->get('/login')->assertOk()
            ->assertSee('<title>Fluxhelp</title>', false)
            ->assertSee('Acesso restrito a colaboradores.')
            ->assertSee('--c-indigo-500:79 70 229;', false);
    }

    public function test_saved_brand_appears_on_login_page_and_header(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put('/admin/marca', $this->validData([
            'produto' => 'Central de TI',
            'empresa' => 'Acme Ltda',
            'cor' => '#FACC15',
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('#facc15', Brand::color());

        $this->actingAs($admin)->get('/admin/marca')->assertOk()
            ->assertSee('<title>Marca · Central de TI</title>', false)
            ->assertSee('Central de TI · Acme Ltda');

        auth()->logout();

        $this->get('/login')->assertOk()
            ->assertSee('<title>Central de TI</title>', false)
            ->assertSee('Acesso restrito a colaboradores Acme Ltda.')
            ->assertSee('--c-indigo-500:250 204 21;', false)
            ->assertSee('--brand-contrast:0 0 0;', false); // amarelo claro: texto preto nos botões
    }

    public function test_dark_color_gets_white_text_on_buttons(): void
    {
        Setting::put('marca.cor', '#1e3a8a');

        $this->get('/login')->assertSee('--brand-contrast:255 255 255;', false);
    }

    public function test_rejects_invalid_values(): void
    {
        $this->actingAs(User::factory()->admin()->create())->put('/admin/marca', [
            'produto' => '',
            'cor' => 'laranja',
            'logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'),
        ])->assertSessionHasErrors(['produto', 'cor', 'logo']);

        $this->assertNull(Setting::get('marca.cor'));
    }

    public function test_uploaded_logo_replaces_the_default_and_old_file_is_deleted(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put('/admin/marca', $this->validData([
            'logo' => UploadedFile::fake()->image('logo.png', 300, 80),
        ]))->assertSessionHasNoErrors();

        $first = Brand::logoPath();
        Storage::disk('public')->assertExists($first);
        $this->actingAs($admin)->get('/admin/marca')->assertSee(Storage::disk('public')->url($first));

        $this->actingAs($admin)->put('/admin/marca', $this->validData([
            'logo' => UploadedFile::fake()->image('novo.webp', 300, 80),
        ]))->assertSessionHasNoErrors();

        $second = Brand::logoPath();
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);

        // Salvar sem enviar arquivo mantém o logo atual
        $this->actingAs($admin)->put('/admin/marca', $this->validData())->assertSessionHasNoErrors();
        $this->assertSame($second, Brand::logoPath());

        $this->actingAs($admin)->put('/admin/marca', $this->validData(['remover_logo' => '1']))->assertSessionHasNoErrors();
        $this->assertNull(Brand::logoPath());
        Storage::disk('public')->assertMissing($second);
    }

    public function test_ticket_email_uses_brand_logo_color_and_company(): void
    {
        Storage::fake('public');
        Setting::putMany(['marca.logo' => 'marca/logo.png', 'marca.cor' => '#0f766e', 'marca.empresa' => 'Acme Ltda']);

        $user = User::factory()->create();
        $ticket = Ticket::factory()->create(['requester_id' => $user->id]);

        $html = (string) (new TicketNotification($ticket, 'novo', 'Chamado aberto'))->toMail($user)->render();

        $this->assertStringContainsString(Storage::disk('public')->url('marca/logo.png'), $html);
        $this->assertStringContainsString('background-color: #0f766e', $html);
        $this->assertStringContainsString('Acme Ltda', $html);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validData(array $overrides = []): array
    {
        return $overrides + ['produto' => 'Fluxhelp', 'empresa' => '', 'cor' => '#4f46e5'];
    }

    public function test_brand_and_email_settings_are_in_the_menu_for_admins_only(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/painel')
            ->assertSee(route('admin.branding.index'))->assertSee(route('admin.email-settings.index'));

        $this->actingAs(User::factory()->create())->get('/painel')
            ->assertDontSee(route('admin.branding.index'))->assertDontSee(route('admin.email-settings.index'));
    }
}
