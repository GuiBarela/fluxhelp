<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Employee;
use App\Models\User;
use App\Support\EmailAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Caso real (24/11): "spsgestão" digitado com til virou "xn--spsgesto-xza" no cadastro do funcionário. */
class EmailNormalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalize(): void
    {
        $this->assertSame('maria.souza@empresao.com.br', EmailAddress::normalize('maria.souza@xn--empreso-2wa.com.br'));
        $this->assertSame('maria.souza@empresao.com.br', EmailAddress::normalize(' Maria.Souza@Empresão.com.br '));
        $this->assertSame('joao.conceicao@empresa.com.br', EmailAddress::normalize('joão.conceição@empresa.com.br'));
        $this->assertSame('ok@empresa.com.br', EmailAddress::normalize('ok@empresa.com.br'));
        $this->assertNull(EmailAddress::normalize(null));
        $this->assertSame('', EmailAddress::normalize(''));
    }

    public function test_employee_form_saves_the_email_without_accent_or_punycode(): void
    {
        $hr = User::factory()->withPermissions([...Permission::defaults(), Permission::EmployeesManage])->create();

        // O que o navegador envia quando alguém digita "spsgestão" num campo de e-mail
        $this->actingAs($hr)->post(route('employees.store'), [
            'name' => 'Maria', 'email' => 'maria.souza@xn--empreso-2wa.com.br', 'active' => '1',
        ])->assertRedirect();

        $this->assertSame('maria.souza@empresao.com.br', Employee::firstOrFail()->email);
    }

    public function test_login_still_works_when_typed_with_accent(): void
    {
        User::factory()->create(['email' => 'ana@empresao.com.br', 'password' => 'senha-forte-123']);

        $this->post('/login', ['email' => 'Ana@empresão.com.br', 'password' => 'senha-forte-123'])->assertRedirect();
        $this->assertAuthenticated();
    }
}
