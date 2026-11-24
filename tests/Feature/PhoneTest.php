<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Phone;
use App\Models\PhoneLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Controle de celulares (sem guardar senhas: o Fluxhelp não tem cofre de senhas). */
class PhoneTest extends TestCase
{
    use RefreshDatabase;

    private function ti(): User
    {
        return User::factory()->withPermissions([...Permission::defaults(), Permission::Phones])->create();
    }

    public function test_register_and_edit_are_logged_and_no_password_is_stored(): void
    {
        $ti = $this->ti();

        $this->actingAs($ti)->post(route('phones.store'), [
            'brand' => 'Samsung', 'model' => 'Galaxy A54', 'phone_number' => '(19) 99999-0000', 'color' => 'Preto',
            'imei' => '35 123456 789012 3', 'imei2' => '351234567890124', 'email' => 'vendas1@empresa.test',
            'password' => 'S3nh@-do-Google', 'recovery_email' => 'ti@empresa.test', 'notes' => 'Chip Vivo',
        ])->assertRedirect(route('phones.index'));

        $phone = Phone::firstOrFail();
        $this->assertSame('351234567890123', $phone->imei);
        $this->assertFalse(Schema::hasColumn('phones', 'password'));

        $this->actingAs($ti)->get(route('phones.index'))->assertOk()
            ->assertSee('Galaxy A54')->assertSee('351234567890123')->assertDontSee('S3nh@-do-Google');

        $this->actingAs($ti)->put(route('phones.update', $phone), ['brand' => 'Samsung', 'model' => 'Galaxy A55'])->assertRedirect();
        $this->assertSame('Galaxy A55', $phone->fresh()->model);
        $this->assertSame(['criou', 'alterou'], PhoneLog::orderBy('id')->pluck('action')->all());
    }

    public function test_imei_validation(): void
    {
        $ti = $this->ti();
        Phone::create(['brand' => 'Apple', 'model' => 'iPhone 13', 'imei' => '351234567890123']);

        $this->actingAs($ti)->post(route('phones.store'), ['brand' => 'Apple', 'model' => 'iPhone 14', 'imei' => '351234567890123'])->assertSessionHasErrors('imei');
        $this->actingAs($ti)->post(route('phones.store'), ['brand' => 'Apple', 'model' => 'iPhone 14', 'imei' => '123'])->assertSessionHasErrors('imei');
        $this->actingAs($ti)->post(route('phones.store'), ['brand' => 'Apple', 'model' => 'iPhone 14', 'imei' => '359999999999999', 'imei2' => '359999999999999'])->assertSessionHasErrors('imei2');
    }

    public function test_access_needs_the_routine(): void
    {
        Phone::create(['brand' => 'Motorola', 'model' => 'G54']);

        // Sem a rotina (inclusive administrador): sem acesso
        $this->actingAs(User::factory()->create())->get(route('phones.index'))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get(route('phones.index'))->assertForbidden();

        // Com a rotina ou superadministrador: entra direto
        $this->actingAs($this->ti())->get(route('phones.index'))->assertOk()->assertSee('G54');
        $super = User::factory()->superAdmin()->create();
        $this->actingAs($super)->get(route('phones.index'))->assertOk();

        $csv = $this->actingAs($super)->get(route('phones.export', ['format' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('IMEI', $csv);
    }
}
