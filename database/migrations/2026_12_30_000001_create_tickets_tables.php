<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained();
            $table->string('category', 20);
            $table->string('status', 20);
            $table->timestamp('last_message_at');
            $table->timestamps();
            $table->index(['status', 'last_message_at']);
        });

        Schema::create('ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            // The staff member who wrote it; null means the customer did.
            $table->foreignId('user_id')->nullable()->constrained();
            // The staff member who wrote down the customer's words, e.g. on the phone.
            $table->foreignId('written_by')->nullable()->constrained('users');
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_messages');
        Schema::dropIfExists('tickets');
    }
};
