<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Acompanhantes (CC) dos chamados e apontamento de horas da equipe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_watchers', function (Blueprint $table) {
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['ticket_id', 'user_id']);
        });

        Schema::create('ticket_time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->unsignedInteger('minutes');
            $table->date('worked_on');
            $table->string('description')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'worked_on']); // relatório de horas por técnico e período
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_time_entries');
        Schema::dropIfExists('ticket_watchers');
    }
};
