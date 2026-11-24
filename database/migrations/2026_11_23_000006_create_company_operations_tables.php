<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Operação da empresa (fora da TI):
 *  - request_types / sector_requests (+ mensagens e anexos): pedidos aos setores (RH, Financeiro...), cada setor com sua fila;
 *  - supply_items / supply_movements: estoques dos setores (limpeza, cozinha...) com aviso de estoque baixo;
 *  - company_assets / company_asset_events: patrimônio fora da TI (móveis, eletrodomésticos, ar-condicionado...);
 *  - expense_claims / expense_items / expense_attachments: reembolso de despesas;
 *  - policies / policy_versions / policy_acceptances: políticas e documentos internos com aceite por versão.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---- Pedidos aos setores ----
        Schema::create('request_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sector_id')->constrained()->cascadeOnDelete(); // setor que atende
            $table->string('name');
            $table->string('description', 500)->nullable();
            $table->unsignedSmallInteger('sla_hours')->nullable();  // prazo para concluir
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('sector_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sector_id')->constrained();  // setor que atende
            $table->foreignId('request_type_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('requester_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('description');
            $table->string('status', 25)->default('aberto');
            $table->timestamp('due_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();

            $table->index(['sector_id', 'status']);
        });

        Schema::create('sector_request_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sector_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body')->nullable();
            $table->boolean('internal')->default(false); // nota interna do setor
            $table->string('event', 100)->nullable();    // ex.: "Assumido por Ana", "Concluído"
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sector_request_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sector_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('path');
            $table->string('name');
            $table->unsignedInteger('size')->default(0);
            $table->timestamp('created_at')->nullable();
        });

        // ---- Estoques dos setores ----
        Schema::create('supply_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sector_id')->constrained()->cascadeOnDelete();        // de quem é o estoque
            $table->foreignId('alert_sector_id')->nullable()->constrained('sectors')->nullOnDelete(); // quem recebe o aviso
            $table->string('name');
            $table->string('category', 100)->nullable();
            $table->string('unit', 15)->default('un');
            $table->decimal('quantity', 10, 2)->default(0);
            $table->decimal('min_quantity', 10, 2)->default(0);
            $table->string('location')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamp('low_alerted_at')->nullable();
            $table->timestamps();

            $table->unique(['sector_id', 'name']);
        });

        Schema::create('supply_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 10);                 // entrada, saida, ajuste
            $table->decimal('quantity', 10, 2);         // sempre positivo (ajuste: o saldo novo)
            $table->decimal('balance', 10, 2);          // saldo depois do movimento
            $table->string('reason')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        // ---- Patrimônio fora da TI ----
        Schema::create('company_assets', function (Blueprint $table) {
            $table->id();
            $table->string('tag', 50)->unique();
            $table->string('name');
            $table->string('category', 30)->default('movel');
            $table->string('status', 15)->default('em_uso');
            $table->foreignId('sector_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('location')->nullable();
            $table->string('brand', 100)->nullable();
            $table->string('model', 100)->nullable();
            $table->string('serial_number', 100)->nullable();
            $table->date('purchase_date')->nullable();
            $table->decimal('purchase_value', 12, 2)->nullable();
            $table->date('warranty_until')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('company_asset_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_asset_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->timestamp('created_at')->nullable();
        });

        // ---- Reembolso de despesas ----
        Schema::create('expense_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requester_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sector_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->string('status', 15)->default('enviado');
            $table->decimal('total', 12, 2)->default(0);
            $table->string('pix_key')->nullable();      // onde a pessoa quer receber (opcional)
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('paid_on')->nullable();
            $table->string('payment_note')->nullable();
            $table->timestamps();
        });

        Schema::create('expense_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_claim_id')->constrained()->cascadeOnDelete();
            $table->date('spent_on');
            $table->string('category', 20)->default('outros');
            $table->string('description');
            $table->decimal('amount', 12, 2);
        });

        Schema::create('expense_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_claim_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('path');
            $table->string('name');
            $table->unsignedInteger('size')->default(0);
            $table->timestamp('created_at')->nullable();
        });

        // ---- Políticas e documentos internos ----
        Schema::create('policies', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('category', 30)->default('politica');
            $table->string('summary', 500)->nullable();
            $table->boolean('requires_acceptance')->default(true);
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('policy_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('policy_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->text('body')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('changes', 1000)->nullable(); // o que mudou
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at');

            $table->unique(['policy_id', 'number']);
        });

        Schema::create('policy_acceptances', function (Blueprint $table) {
            $table->foreignId('policy_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('accepted_at');
            $table->string('ip', 45)->nullable();
            $table->primary(['policy_version_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach ([
            'policy_acceptances', 'policy_versions', 'policies',
            'expense_attachments', 'expense_items', 'expense_claims',
            'company_asset_events', 'company_assets',
            'supply_movements', 'supply_items',
            'sector_request_attachments', 'sector_request_messages', 'sector_requests', 'request_types',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
