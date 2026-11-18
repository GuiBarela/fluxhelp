<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prazo (SLA) em horário comercial:
 *  - settings: configurações editáveis pela tela (expediente, automações...);
 *  - holidays: feriados em que o prazo não corre;
 *  - tickets: início do prazo, pausa enquanto "aguardando usuário" e marcas dos avisos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name');
            $table->timestamps();
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->timestamp('sla_started_at')->nullable()->after('due_at');
            $table->timestamp('sla_paused_at')->nullable()->after('sla_started_at');
            $table->unsignedInteger('sla_paused_minutes')->default(0)->after('sla_paused_at');
            $table->timestamp('sla_warned_at')->nullable()->after('sla_paused_minutes');
            $table->timestamp('sla_breached_at')->nullable()->after('sla_warned_at');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', fn (Blueprint $table) => $table->dropColumn([
            'sla_started_at', 'sla_paused_at', 'sla_paused_minutes', 'sla_warned_at', 'sla_breached_at',
        ]));
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('settings');
    }
};
