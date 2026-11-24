<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gestão de TI no estilo ITSM (só acrescenta; não altera dados existentes):
 *  - problems: causa raiz que junta vários chamados (incidentes) parecidos;
 *  - change_requests: mudanças planejadas (ex.: troca do firewall), com aprovação;
 *  - status_notices: avisos no topo do painel ("e-mail fora do ar, já estamos resolvendo");
 *  - tickets: equipamento (ativo) do chamado, chamado em que foi mesclado e problema vinculado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('problems', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description');
            $table->string('status')->default('investigando'); // investigando | causa_identificada | resolvido
            $table->text('root_cause')->nullable();
            $table->text('workaround')->nullable();
            $table->text('solution')->nullable();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('change_requests', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description');
            $table->string('risk')->default('baixo');            // baixo | medio | alto
            $table->string('status')->default('planejada');      // planejada | aprovada | em_execucao | concluida | falhou | cancelada
            $table->text('impact')->nullable();                  // quem/o que fica afetado
            $table->text('rollback_plan')->nullable();
            $table->dateTime('scheduled_start');
            $table->dateTime('scheduled_end')->nullable();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->text('result_notes')->nullable();
            $table->foreignId('problem_id')->nullable()->constrained('problems')->nullOnDelete();
            $table->timestamps();

            $table->index('scheduled_start');
        });

        Schema::create('status_notices', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('message')->nullable();
            $table->string('level')->default('incidente');      // incidente | manutencao | informativo
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('change_request_id')->nullable()->constrained('change_requests')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('asset_id')->nullable()->after('category_id')->constrained('assets')->nullOnDelete();
            $table->foreignId('merged_into_id')->nullable()->after('asset_id')->constrained('tickets')->nullOnDelete();
            $table->foreignId('problem_id')->nullable()->after('merged_into_id')->constrained('problems')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('problem_id');
            $table->dropConstrainedForeignId('merged_into_id');
            $table->dropConstrainedForeignId('asset_id');
        });
        Schema::dropIfExists('status_notices');
        Schema::dropIfExists('change_requests');
        Schema::dropIfExists('problems');
    }
};
