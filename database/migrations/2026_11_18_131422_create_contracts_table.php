<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Contratos com fornecedores (link de internet, outsourcing de impressão, suporte...).
     * O aviso prévio serve para lembrar a TI de cancelar antes da renovação automática.
     */
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('supplier');
            $table->string('kind', 20)->default('outro');
            $table->date('starts_at')->nullable();
            $table->date('ends_at')->nullable();
            $table->decimal('monthly_value', 12, 2)->nullable();
            $table->boolean('auto_renew')->default(false);
            $table->unsignedSmallInteger('notice_days')->default(30);
            $table->string('contact')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contracts');
    }
};
