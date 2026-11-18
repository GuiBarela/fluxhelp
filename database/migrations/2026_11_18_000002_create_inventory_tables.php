<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ativos: itens patrimoniados, controlados um a um.
        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->string('tag', 50)->unique();            // nº de patrimônio
            $table->string('name');
            $table->string('type', 30)->index();
            $table->string('status', 30)->default('estoque')->index();
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->string('serial_number')->nullable()->index();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete(); // responsável
            $table->string('location')->nullable();
            $table->date('purchase_date')->nullable();
            $table->decimal('purchase_value', 12, 2)->nullable();
            $table->date('warranty_until')->nullable();
            $table->text('specs')->nullable();              // configuração (CPU, RAM, disco...)
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('asset_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->timestamps();
        });

        // Estoque: itens de consumo controlados por quantidade (toner, cabos, mouses...).
        Schema::create('stock_items', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('category')->nullable();
            $table->string('unit', 10)->default('un');
            $table->integer('quantity')->default(0);
            $table->integer('min_quantity')->default(0);
            $table->string('location')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete(); // quem recebeu (saída)
            $table->string('type', 10);                      // entrada | saida
            $table->unsignedInteger('quantity');
            $table->string('reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_items');
        Schema::dropIfExists('asset_events');
        Schema::dropIfExists('assets');
    }
};
