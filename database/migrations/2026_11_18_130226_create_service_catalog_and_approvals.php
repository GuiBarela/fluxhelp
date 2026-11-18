<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de serviços com aprovação:
 *  - sectors.manager_id: gestor do setor (aprova as solicitações das pessoas do setor);
 *  - service_items: serviços do catálogo, com campos próprios e regra de aprovação;
 *  - tickets: de qual serviço veio, respostas do formulário e dados da aprovação.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sectors', function (Blueprint $table) {
            $table->foreignId('manager_id')->nullable()->after('description')->constrained('users')->nullOnDelete();
        });

        Schema::create('service_items', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('description')->nullable();
            $table->string('icon', 16)->nullable();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('priority', 20)->default('media');
            $table->json('fields')->nullable();               // [{label, type, required, options}]
            $table->boolean('requires_approval')->default(false);
            $table->string('approver_mode', 20)->default('gestor'); // gestor | usuario
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('service_item_id')->nullable()->after('category_id')->constrained()->nullOnDelete();
            $table->json('form_data')->nullable()->after('description');
            $table->foreignId('approver_id')->nullable()->after('assignee_id')->constrained('users')->nullOnDelete();
            $table->foreignId('approval_decided_by')->nullable()->after('approver_id')->constrained('users')->nullOnDelete();
            $table->timestamp('approval_decided_at')->nullable()->after('approval_decided_by');
            $table->text('approval_comment')->nullable()->after('approval_decided_at');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_item_id');
            $table->dropConstrainedForeignId('approver_id');
            $table->dropConstrainedForeignId('approval_decided_by');
            $table->dropColumn(['form_data', 'approval_decided_at', 'approval_comment']);
        });
        Schema::dropIfExists('service_items');
        Schema::table('sectors', fn (Blueprint $table) => $table->dropConstrainedForeignId('manager_id'));
    }
};
