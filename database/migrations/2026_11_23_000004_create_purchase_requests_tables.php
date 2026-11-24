<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Solicitações de compra: a pessoa pede, o diretor do setor aprova e o setor de Compras
 * informa cada etapa (cotação, comprado, aguardando entrega, entregue).
 *  - sectors.purchase_approver_id: diretor que aprova as compras pedidas pelo setor;
 *  - purchase_requests / _items / _events (histórico) / _attachments (orçamento, NF...).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sectors', function (Blueprint $table) {
            $table->foreignId('purchase_approver_id')->nullable()->after('manager_id')->constrained('users')->nullOnDelete();
        });

        Schema::create('purchase_requests', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('justification');
            $table->foreignId('requester_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sector_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete(); // diretor indicado no setor
            $table->string('status', 30)->default('aguardando_aprovacao');
            $table->timestamp('status_since')->nullable();   // desde quando está na situação atual ("parado há")
            $table->string('urgency', 10)->default('normal');
            $table->date('needed_by')->nullable();
            $table->decimal('estimated_total', 12, 2)->default(0);
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('purchaser_id')->nullable()->constrained('users')->nullOnDelete(); // quem de Compras cuida
            $table->string('supplier')->nullable();
            $table->decimal('final_total', 12, 2)->nullable();
            $table->string('order_number', 100)->nullable();  // pedido / NF
            $table->date('expected_delivery')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('last_update_at')->nullable();  // último andamento de qualquer tipo
            $table->timestamps();

            $table->index(['status', 'status_since']);
        });

        Schema::create('purchase_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->decimal('quantity', 10, 2)->default(1);
            $table->string('unit', 20)->default('un');
            $table->decimal('unit_price', 12, 2)->nullable(); // valor estimado
            $table->string('link', 500)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
        });

        Schema::create('purchase_request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('purchase_request_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('path');
            $table->string('name');
            $table->unsignedInteger('size')->default(0);
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_request_attachments');
        Schema::dropIfExists('purchase_request_events');
        Schema::dropIfExists('purchase_request_items');
        Schema::dropIfExists('purchase_requests');

        Schema::table('sectors', function (Blueprint $table) {
            $table->dropConstrainedForeignId('purchase_approver_id');
        });
    }
};
