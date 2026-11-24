<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Employee;
use App\Models\Phone;
use App\Models\PhoneLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Linhas telefônicas: número só com dígitos, totais e acesso pela rotina "linhas". */
class PhoneLineTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): User
    {
        return User::factory()->withPermissions([...Permission::defaults(), Permission::PhoneLines])->create();
    }

    public function test_register_line_and_list_totals(): void
    {
        $user = $this->manager();
        $ana = Employee::factory()->create(['name' => 'Ana Vendas']);
        $phone = Phone::create(['brand' => 'Samsung', 'model' => 'A54']);

        $this->actingAs($user)->post(route('phone-lines.store'), [
            'number' => '(19) 99999-0000', 'carrier' => 'Vivo', 'type' => 'pos', 'plan' => 'Empresa 20 GB', 'monthly_cost' => '59.90',
            'iccid' => '8955 1012 3456 7890 123', 'employee_id' => $ana->id, 'phone_id' => $phone->id, 'status' => 'ativa',
        ])->assertRedirect(route('phone-lines.index'));

        $line = PhoneLine::firstOrFail();
        $this->assertSame('19999990000', $line->number);
        $this->assertSame('(19) 99999-0000', $line->formattedNumber());
        $this->assertSame('8955101234567890123', $line->iccid);

        PhoneLine::create(['number' => '1933330000', 'carrier' => 'Claro', 'monthly_cost' => 40, 'status' => 'cancelada']);

        $this->actingAs($user)->get(route('phone-lines.index'))->assertOk()
            ->assertSee('(19) 99999-0000')->assertSee('Ana Vendas')->assertSee('R$ 59,90')
            ->assertDontSee('(19) 3333-0000'); // cancelada sai da lista padrão
        $this->actingAs($user)->get(route('phone-lines.index', ['situacao' => 'cancelada']))->assertSee('(19) 3333-0000');
        $this->actingAs($user)->get(route('phone-lines.index', ['q' => '99999']))->assertSee('(19) 99999-0000');

        // Número repetido (mesmo digitado de outro jeito) não entra
        $this->actingAs($user)->post(route('phone-lines.store'), ['number' => '19 999990000', 'type' => 'pos', 'status' => 'ativa'])->assertSessionHasErrors('number');
        $this->actingAs($user)->post(route('phone-lines.store'), ['number' => '123', 'type' => 'pos', 'status' => 'ativa'])->assertSessionHasErrors('number');

        $csv = $this->actingAs($user)->get(route('phone-lines.export', ['format' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('(19) 99999-0000', $csv);
    }

    public function test_access(): void
    {
        $this->actingAs(User::factory()->create())->get(route('phone-lines.index'))->assertForbidden();
        // Diretoria (administrador) acessa; não pede código do autenticador (não há senhas aqui)
        $this->actingAs(User::factory()->admin()->create())->get(route('phone-lines.index'))->assertOk();
    }
}
