<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ferramentas da diretoria:
 *  - sector_budgets: orçamento anual de compras por setor (avisa em 80% e 100%);
 *  - meetings / meeting_user / action_items: reuniões, decisões e tarefas com responsável e prazo;
 *  - goals / goal_values: metas mensais por setor (meta x realizado);
 *  - announcements / announcement_sector / announcement_reads: comunicados com confirmação de leitura;
 *  - absences: férias e ausências dos funcionários.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sector_budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sector_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('amount', 12, 2);
            $table->timestamp('alerted_80_at')->nullable();
            $table->timestamp('alerted_100_at')->nullable();
            $table->timestamps();

            $table->unique(['sector_id', 'year']);
        });

        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->dateTime('held_at');
            $table->string('location')->nullable();
            $table->text('agenda')->nullable();
            $table->text('minutes')->nullable();     // ata
            $table->text('decisions')->nullable();   // uma decisão por linha
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('meeting_user', function (Blueprint $table) {
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['meeting_id', 'user_id']);
        });

        Schema::create('action_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('details')->nullable();
            $table->foreignId('responsible_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->string('status', 15)->default('pendente'); // pendente, concluida, cancelada
            $table->timestamp('done_at')->nullable();
            $table->text('done_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'due_date']);
        });

        Schema::create('goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sector_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('unit', 12)->default('numero');      // numero, percentual, reais
            $table->string('direction', 6)->default('maior');   // maior (subir é bom) ou menor
            $table->decimal('target', 14, 2)->nullable();       // meta padrão de cada mês
            $table->foreignId('responsible_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('goal_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goal_id')->constrained()->cascadeOnDelete();
            $table->date('month');                              // dia 1 do mês
            $table->decimal('target', 14, 2)->nullable();       // meta só deste mês (senão vale a padrão)
            $table->decimal('actual', 14, 2)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['goal_id', 'month']);
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('body');
            $table->boolean('requires_ack')->default(true);
            $table->string('audience', 10)->default('todos'); // todos, setores
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('announcement_sector', function (Blueprint $table) {
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sector_id')->constrained()->cascadeOnDelete();
            $table->primary(['announcement_id', 'sector_id']);
        });

        Schema::create('announcement_reads', function (Blueprint $table) {
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->primary(['announcement_id', 'user_id']);
        });

        Schema::create('absences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('type', 15)->default('ferias');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['starts_on', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('absences');
        Schema::dropIfExists('announcement_reads');
        Schema::dropIfExists('announcement_sector');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('goal_values');
        Schema::dropIfExists('goals');
        Schema::dropIfExists('action_items');
        Schema::dropIfExists('meeting_user');
        Schema::dropIfExists('meetings');
        Schema::dropIfExists('sector_budgets');
    }
};
