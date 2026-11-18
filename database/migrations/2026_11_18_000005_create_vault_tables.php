<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Senhas de e-mail dos funcionários. A coluna "password" guarda o valor
        // CRIPTOGRAFADO com a APP_KEY (cast "encrypted" no model) — nunca texto puro.
        Schema::create('email_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->unique();
            $table->text('password');
            $table->string('provider')->nullable();   // Microsoft 365, Google Workspace...
            $table->text('notes')->nullable();
            $table->timestamp('password_changed_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Trilha de auditoria: quem viu/criou/alterou/excluiu cada senha.
        Schema::create('vault_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('email_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email');                  // guardado à parte para sobreviver à exclusão
            $table->string('action', 20);             // visualizou | criou | alterou | excluiu
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vault_logs');
        Schema::dropIfExists('email_accounts');
    }
};
