<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('servers', function (Blueprint $table) {
            $table->id();
            $table->string('hostname')->unique();
            $table->string('ip_address', 45)->nullable();
            $table->string('operating_system')->nullable();
            $table->string('roles')->nullable();           // funções: AD, DNS, DHCP, arquivos...
            $table->string('domain')->nullable();          // domínio AD a que pertence (empresa.local)
            $table->string('kind', 20)->default('vm');     // fisico | vm | nuvem
            $table->string('status', 20)->default('online');
            $table->string('location')->nullable();        // rack, host de virtualização, provedor
            $table->text('specs')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('domains', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();              // empresa.com.br / empresa.local
            $table->string('kind', 20)->default('externo'); // externo (internet) | interno (AD)
            $table->string('registrar')->nullable();       // Registro.br, GoDaddy...
            $table->string('dns_provider')->nullable();    // Cloudflare, Route 53, DC interno...
            $table->date('expires_at')->nullable();        // vencimento do registro
            $table->date('ssl_expires_at')->nullable();    // vencimento do certificado
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domains');
        Schema::dropIfExists('servers');
    }
};
