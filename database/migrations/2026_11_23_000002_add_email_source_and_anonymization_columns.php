<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Só acrescenta colunas:
 *  - tickets.source_message_id: e-mail que abriu o chamado (evita abrir duas vezes o mesmo e-mail);
 *  - employee_processes.anonymized_at/by: evidência da anonimização (LGPD) no desligamento.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->string('source_message_id')->nullable()->after('urgency')->index();
        });

        Schema::table('employee_processes', function (Blueprint $table) {
            $table->timestamp('anonymized_at')->nullable()->after('completed_at');
            $table->foreignId('anonymized_by')->nullable()->after('anonymized_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('employee_processes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('anonymized_by');
            $table->dropColumn('anonymized_at');
        });
        Schema::table('tickets', fn (Blueprint $table) => $table->dropColumn('source_message_id'));
    }
};
