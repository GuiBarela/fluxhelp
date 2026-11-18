<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchEscapingTest extends TestCase
{
    use RefreshDatabase;

    public function test_percent_and_underscore_are_searched_literally(): void
    {
        $tech = User::factory()->tecnico()->create();
        Ticket::factory()->create(['title' => 'Desconto de 50% não aplicado']);
        Ticket::factory()->create(['title' => 'Arquivo backup_2026 sumiu']);
        Ticket::factory()->create(['title' => 'Mouse quebrado']);

        $titles = fn (string $q) => $this->actingAs($tech)->get(route('tickets.index', ['q' => $q, 'status' => 'todos']))
            ->viewData('tickets')->pluck('title')->all();

        $this->assertSame(['Desconto de 50% não aplicado'], $titles('%'));
        $this->assertSame(['Arquivo backup_2026 sumiu'], $titles('_'));
        $this->assertSame(['Arquivo backup_2026 sumiu'], $titles('backup_2026'));
    }

    public function test_search_still_matches_inside_words(): void
    {
        Employee::factory()->create(['name' => 'Mariana Lopes', 'active' => true]);
        Employee::factory()->create(['name' => 'Carlos Dias', 'active' => true]);

        $this->actingAs(User::factory()->create())->get(route('employees.index', ['q' => 'riana']))
            ->assertOk()->assertSee('Mariana Lopes')->assertDontSee('Carlos Dias');
    }
}
