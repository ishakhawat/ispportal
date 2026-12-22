<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One attempt to pay an invoice online. It becomes a payment only after the
     * gateway itself confirms it; the callback alone is never trusted.
     */
    public function up(): void
    {
        Schema::create('checkouts', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 26)->unique(); // ours, sent to the gateway
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('gateway', 20);
            $table->integer('amount'); // paisa
            $table->string('currency', 3);
            $table->string('status', 12)->default('pending')->index();
            $table->string('gateway_payment_id', 100)->nullable(); // the gateway's id for this attempt
            $table->string('gateway_txn_id', 100)->nullable(); // its transaction id once paid
            $table->string('failure')->nullable();
            // Set when staff have sent the money back in the gateway's merchant panel.
            $table->string('refund_reference', 100)->nullable();
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->index(['gateway', 'gateway_payment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checkouts');
    }
};
