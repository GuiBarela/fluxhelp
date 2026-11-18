<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Chamados recorrentes (ex.: "Conferir backup" toda segunda às 8h)
     * e o vínculo de cada chamado gerado com a sua recorrência.
     */
    public function up(): void
    {
        Schema::create('recurring_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->text('description');
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('priority', 20)->default('media');
            $table->foreignId('requester_id')->constrained('users');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('frequency', 10); // diaria | semanal | mensal
            $table->unsignedTinyInteger('weekday')->nullable(); // 0 = domingo ... 6 = sábado
            $table->unsignedTinyInteger('day_of_month')->nullable(); // 1..31 (mês curto: último dia)
            $table->string('time', 5)->default('08:00');
            $table->boolean('business_days_only')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamp('next_run_at')->nullable()->index();
            $table->timestamp('last_run_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('recurring_ticket_id')->nullable()->after('service_item_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recurring_ticket_id');
        });

        Schema::dropIfExists('recurring_tickets');
    }
};
