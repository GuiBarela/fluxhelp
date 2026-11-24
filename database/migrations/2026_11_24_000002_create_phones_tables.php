<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Controle de celulares da empresa: aparelho, linha, IMEIs e a conta (e-mail/senha) configurada nele.
 * A senha é criptografada com a APP_KEY (como no Cofre) e cada visualização fica em phone_logs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('phones', function (Blueprint $table) {
            $table->id();
            $table->string('brand', 60);
            $table->string('model', 100);
            $table->string('phone_number', 30)->nullable();
            $table->string('color', 40)->nullable();
            $table->string('imei', 20)->nullable()->unique();
            $table->string('imei2', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('recovery_email')->nullable();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete(); // com quem está
            $table->text('notes')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('phone_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('phone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('label');                       // "Samsung A54 · (19) 99999-0000" (fica mesmo se o aparelho for excluído)
            $table->string('action', 20);                  // criou, alterou, visualizou, excluiu
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phone_logs');
        Schema::dropIfExists('phones');
    }
};
