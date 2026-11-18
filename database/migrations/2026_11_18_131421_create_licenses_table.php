<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Licenças de software (Office, antivírus, AutoCAD...) e para quem/qual
     * equipamento cada uma está atribuída — assim dá para ver quantas sobram.
     */
    public function up(): void
    {
        Schema::create('licenses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('vendor')->nullable();
            $table->string('kind', 20)->default('assinatura'); // assinatura | perpetua
            $table->unsignedInteger('seats')->nullable(); // vazio = ilimitada
            $table->text('license_key')->nullable(); // criptografada (APP_KEY)
            $table->decimal('cost', 12, 2)->nullable();
            $table->string('billing', 10)->nullable(); // mensal | anual | unico
            $table->date('purchased_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('license_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('license_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('asset_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('license_assignments');
        Schema::dropIfExists('licenses');
    }
};
