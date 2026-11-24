<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ferramentas dos gestores e da diretoria:
 *  - approval_delegations: substituto que aprova por alguém num período (férias, viagem);
 *  - one_on_ones / one_on_one_items: conversas individuais do gestor com cada pessoa e o que ficou combinado;
 *  - projects / project_milestones / project_updates: projetos com marcos e situação (verde/amarelo/vermelho);
 *  - suppliers / supplier_ratings (+ purchase_requests.supplier_id): fornecedores e avaliação a cada entrega;
 *  - vehicles / vehicle_events: frota (motorista, km, revisões, seguro, licenciamento, multas).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_delegations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();      // quem viaja / sai de férias
            $table->foreignId('delegate_id')->constrained('users')->cascadeOnDelete(); // quem aprova no lugar
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['delegate_id', 'starts_on', 'ends_on']);
        });

        Schema::create('one_on_ones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manager_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('held_on');
            $table->text('notes')->nullable();       // só o gestor e a diretoria veem
            $table->date('next_on')->nullable();     // próxima conversa combinada
            $table->timestamps();
        });

        Schema::create('one_on_one_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('one_on_one_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('owner', 12)->default('colaborador'); // gestor ou colaborador
            $table->date('due_date')->nullable();
            $table->timestamp('done_at')->nullable();
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sector_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 15)->default('em_andamento');
            $table->string('health', 10)->default('verde');
            $table->date('starts_on')->nullable();
            $table->date('due_on')->nullable();
            $table->decimal('budget', 12, 2)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('project_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->foreignId('responsible_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
        });

        Schema::create('project_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('health', 10)->nullable();
            $table->text('note');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('document', 20)->nullable();   // CNPJ/CPF
            $table->string('category', 100)->nullable();
            $table->string('contact_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('website')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('supplier_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('delivery');   // prazo 1–5
            $table->unsignedTinyInteger('quality');    // qualidade 1–5
            $table->string('comment', 1000)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('supplier')->constrained()->nullOnDelete();
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('plate', 10)->unique();
            $table->string('model');
            $table->string('brand', 60)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('color', 30)->nullable();
            $table->string('status', 15)->default('disponivel');
            $table->foreignId('sector_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->unsignedInteger('km')->default(0);
            $table->date('insurance_until')->nullable();
            $table->date('licensing_due')->nullable();     // licenciamento / IPVA
            $table->date('next_service_on')->nullable();
            $table->unsignedInteger('next_service_km')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('vehicle_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 15);                    // km, revisao, manutencao, abastecimento, multa, sinistro, motorista
            $table->date('happened_on');
            $table->unsignedInteger('km')->nullable();
            $table->decimal('cost', 12, 2)->nullable();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete(); // motorista (multa, troca)
            $table->string('description', 1000)->nullable();
            $table->date('due_on')->nullable();            // vencimento da multa
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_events');
        Schema::dropIfExists('vehicles');
        Schema::table('purchase_requests', fn (Blueprint $table) => $table->dropConstrainedForeignId('supplier_id'));
        Schema::dropIfExists('supplier_ratings');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('project_updates');
        Schema::dropIfExists('project_milestones');
        Schema::dropIfExists('projects');
        Schema::dropIfExists('one_on_one_items');
        Schema::dropIfExists('one_on_ones');
        Schema::dropIfExists('approval_delegations');
    }
};
