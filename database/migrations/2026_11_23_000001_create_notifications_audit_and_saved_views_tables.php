<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Só acrescenta tabelas:
 *  - notifications: avisos dentro do painel (o "sininho"), no formato padrão do Laravel;
 *  - audit_logs: quem mudou usuários, setores, permissões e configurações (e entradas no painel);
 *  - saved_views: filas salvas da lista de chamados ("Meus abertos", "Sem responsável"...).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name')->nullable();          // guarda o nome mesmo se a conta for apagada
            $table->string('event');                          // criado | alterado | excluido | login | login_falhou | logout | senha_redefinida
            $table->string('subject_type')->nullable();       // ex.: Usuário, Setor, Configuração
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label')->nullable();      // ex.: nome do usuário alterado
            $table->json('changes')->nullable();              // {campo: [antes, depois]}
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
            $table->index('created_at');
        });

        Schema::create('saved_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->json('filters');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_views');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('notifications');
    }
};
