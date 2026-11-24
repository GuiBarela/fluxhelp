<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - Organograma: gestor imediato de cada funcionário.
 * - Vencimentos da empresa: aluguel, seguros, alvarás, certificados e outros documentos com validade.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('manager_id')->nullable()->after('sector_id')->constrained('employees')->nullOnDelete();
        });

        Schema::create('company_deadlines', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('kind', 30)->default('outro');
            $table->string('issuer')->nullable();          // órgão, seguradora, locador, fornecedor
            $table->foreignId('sector_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('responsible_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('expires_at');
            $table->unsignedSmallInteger('notice_days')->default(30); // começa a avisar N dias antes
            $table->unsignedSmallInteger('renew_months')->nullable(); // renova a cada N meses (12 = anual)
            $table->decimal('cost', 12, 2)->nullable();
            $table->string('cost_period', 10)->default('anual');     // mensal, anual, unico
            $table->string('document_path')->nullable();
            $table->string('document_name')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamp('renewed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['active', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_deadlines');

        Schema::table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('manager_id');
        });
    }
};
