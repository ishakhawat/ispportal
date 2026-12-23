<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reseller_id')->constrained('users')->restrictOnDelete();
            $table->string('kind', 20);
            // Paisa; negative when money leaves the wallet. The balance is the sum.
            $table->bigInteger('amount');
            // One entry per bill: paid from the wallet, or commission on a bill paid another way.
            $table->foreignId('invoice_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('note', 255)->nullable();
            // The receipt of a top-up, so sending the form twice adds the money once.
            $table->string('reference', 100)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['reseller_id', 'reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_entries');
    }
};
