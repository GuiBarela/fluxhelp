<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Diretório de funcionários (mantido pelo RH). É separado da tabela "users":
     * nem todo funcionário precisa ter login no sistema.
     */
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('department')->nullable()->index();
            $table->string('job_title')->nullable();
            $table->string('email')->nullable()->unique();
            $table->string('phone', 30)->nullable();     // número corporativo
            $table->string('extension', 10)->nullable(); // ramal interno
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
