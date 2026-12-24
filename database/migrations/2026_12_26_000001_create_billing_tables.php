<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            // The day their paid time runs out; null until their first bill.
            $table->date('expires_at')->nullable()->after('status')->index();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->nullable()->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->date('period_start');
            $table->date('period_end'); // exclusive: the next period starts here
            $table->date('due_at')->index();
            $table->string('status', 10)->default('unpaid');
            $table->string('currency', 3);
            $table->integer('subtotal'); // paisa, before VAT
            $table->integer('vat');
            $table->integer('total');
            // What the reseller earns when this bill is paid, at the prices of the day it was issued.
            $table->integer('reseller_margin')->default(0);
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            // The list of paid bills, newest payment first.
            $table->index(['status', 'paid_at']);
            // One bill per customer per period, so running the billing job twice bills nobody twice.
            $table->unique(['customer_id', 'period_start']);
        });

        // A line waits with no invoice (a mid-period charge or credit) until the next bill takes it.
        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->string('description');
            $table->integer('amount'); // paisa; negative for a credit
            $table->timestamps();

            $table->index(['customer_id', 'invoice_id']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('method', 20);
            $table->integer('amount');
            $table->string('reference', 100)->nullable();
            // Online payments (Slice 8): the gateway's id, unique so a replayed callback pays nothing twice.
            $table->string('gateway_txn_id', 100)->nullable()->unique();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('expires_at'));
    }
};
