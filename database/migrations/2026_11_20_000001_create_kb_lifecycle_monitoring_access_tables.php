<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Segunda leva de ITSM (só acrescenta; não altera dados existentes):
 *  - knowledge_articles: base de conhecimento (artigos para usuários e procedimentos internos);
 *  - employee_processes / _items: admissão e desligamento com checklist;
 *  - tickets: prazo de primeira resposta, impacto e urgência; categories: prazo próprio;
 *  - it_services / _components + change_request_it_service: mapa de serviços (o que depende do quê);
 *  - monitors: monitoramento de servidores e serviços (ping, porta, site);
 *  - access_reviews / _items: revisão trimestral de acessos por setor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_articles', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->longText('body');
            $table->string('audience')->default('publico'); // publico | interno
            $table->boolean('published')->default(true);
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('problem_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('source_ticket_id')->nullable()->constrained('tickets')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('helpful')->default(0);     // "isso resolveu" (evitou chamado)
            $table->timestamps();
        });

        Schema::create('employee_processes', function (Blueprint $table) {
            $table->id();
            $table->string('type');                              // admissao | desligamento
            $table->string('person_name');
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sector_id')->nullable()->constrained()->nullOnDelete();
            $table->string('job_title')->nullable();
            $table->date('effective_date');
            $table->text('notes')->nullable();
            $table->string('status')->default('aberto');         // aberto | concluido | cancelado
            $table->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('employee_process_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_process_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('link')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->timestamp('first_response_due_at')->nullable()->after('due_at');
            $table->timestamp('first_response_at')->nullable()->after('first_response_due_at');
            $table->string('impact')->nullable()->after('priority');     // individual | setor | empresa
            $table->string('urgency')->nullable()->after('impact');      // baixa | media | alta
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->unsignedSmallInteger('sla_hours')->nullable()->after('default_assignee_id');
        });

        Schema::create('it_services', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->string('criticality')->default('media');     // baixa | media | alta
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Do que cada serviço depende: servidores, domínios, equipamentos, contratos ou outros serviços.
        Schema::create('it_service_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('it_service_id')->constrained()->cascadeOnDelete();
            $table->string('component_type');
            $table->unsignedBigInteger('component_id');
            $table->timestamps();
            $table->unique(['it_service_id', 'component_type', 'component_id'], 'it_service_component_unique');
        });

        Schema::create('change_request_it_service', function (Blueprint $table) {
            $table->foreignId('change_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('it_service_id')->constrained()->cascadeOnDelete();
            $table->primary(['change_request_id', 'it_service_id']);
        });

        Schema::create('monitors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type');                              // ping | porta | site
            $table->string('target');                            // host/IP ou URL
            $table->unsignedInteger('port')->nullable();
            $table->foreignId('it_service_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('server_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->boolean('publish_notice')->default(true);    // avisar todo mundo no topo do painel quando cair
            $table->string('status')->default('desconhecido');   // no_ar | fora | desconhecido
            $table->unsignedInteger('failures')->default(0);     // falhas seguidas
            $table->unsignedInteger('latency_ms')->nullable();
            $table->string('last_error')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('status_notice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('access_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('period');                            // ex.: 2026-T4
            $table->foreignId('sector_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete(); // null = administradores
            $table->date('due_at');
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['period', 'sector_id']);
        });

        Schema::create('access_review_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('access_review_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('permissions');                         // o que a pessoa podia acessar no momento da revisão
            $table->string('decision')->nullable();              // manter | remover
            $table->string('comment')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_review_items');
        Schema::dropIfExists('access_reviews');
        Schema::dropIfExists('monitors');
        Schema::dropIfExists('change_request_it_service');
        Schema::dropIfExists('it_service_components');
        Schema::dropIfExists('it_services');
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('sla_hours'));
        Schema::table('tickets', fn (Blueprint $table) => $table->dropColumn(['first_response_due_at', 'first_response_at', 'impact', 'urgency']));
        Schema::dropIfExists('employee_process_items');
        Schema::dropIfExists('employee_processes');
        Schema::dropIfExists('knowledge_articles');
    }
};
