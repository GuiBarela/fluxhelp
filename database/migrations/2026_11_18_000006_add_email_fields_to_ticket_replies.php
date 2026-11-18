<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_replies', function (Blueprint $table) {
            $table->string('via', 10)->default('web')->after('is_internal');              // web | email
            $table->string('email_message_id')->nullable()->unique()->after('via');        // evita registrar o mesmo e-mail 2x
        });
    }

    public function down(): void
    {
        Schema::table('ticket_replies', function (Blueprint $table) {
            $table->dropUnique(['email_message_id']);
            $table->dropColumn(['via', 'email_message_id']);
        });
    }
};
