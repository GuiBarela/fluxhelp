<?php

namespace Tests\Feature;

use App\Support\Health;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database']);
    }

    public function test_healthy_when_scheduler_beats_and_queue_is_empty(): void
    {
        Artisan::call('schedule:run');

        $this->get('/saude')
            ->assertOk()
            ->assertExactJson(['status' => 'ok', 'verificacoes' => ['banco' => 'ok', 'agendador' => 'ok', 'fila' => 'ok']]);
    }

    public function test_fails_when_scheduler_never_ran_or_stopped(): void
    {
        $this->get('/saude')->assertStatus(503)->assertJsonPath('verificacoes.agendador', 'falha');

        Health::recordHeartbeat();
        $this->travel(Health::SCHEDULER_TOLERANCE_MINUTES + 1)->minutes();

        $this->get('/saude')->assertStatus(503)->assertJsonPath('verificacoes.agendador', 'falha');
    }

    public function test_fails_when_queue_is_stuck(): void
    {
        Health::recordHeartbeat();
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => now()->subMinutes(Health::QUEUE_TOLERANCE_MINUTES + 5)->getTimestamp(),
            'created_at' => now()->subMinutes(Health::QUEUE_TOLERANCE_MINUTES + 5)->getTimestamp(),
        ]);

        $this->get('/saude')
            ->assertStatus(503)
            ->assertJsonPath('verificacoes.fila', 'falha')
            ->assertJsonPath('verificacoes.agendador', 'ok');
    }
}
