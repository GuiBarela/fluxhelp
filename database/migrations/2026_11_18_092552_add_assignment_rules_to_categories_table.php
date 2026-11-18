<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Atribuição automática por categoria:
 *  manual      → como antes, alguém da TI assume;
 *  fixo        → sempre para o técnico escolhido;
 *  equilibrado → para quem da equipe tiver menos chamados em aberto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('assignment_mode', 20)->default('manual')->after('active');
            $table->foreignId('default_assignee_id')->nullable()->after('assignment_mode')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_assignee_id');
            $table->dropColumn('assignment_mode');
        });
    }
};
