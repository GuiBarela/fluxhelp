<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Linhas telefônicas da empresa (número, operadora, plano, custo, chip e com quem está). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('phone_lines', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();          // só os dígitos (ex.: 19999990000)
            $table->string('carrier', 40)->nullable();       // operadora
            $table->string('type', 12)->default('pos');      // pos, pre, dados
            $table->string('plan')->nullable();
            $table->decimal('monthly_cost', 10, 2)->nullable();
            $table->string('iccid', 25)->nullable();         // número do chip
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sector_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('phone_id')->nullable()->constrained()->nullOnDelete(); // aparelho em que está
            $table->string('status', 12)->default('ativa');  // ativa, suspensa, cancelada
            $table->text('notes')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phone_lines');
    }
};
