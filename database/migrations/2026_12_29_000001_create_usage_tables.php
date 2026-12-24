<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bytes each customer moved per day (company time zone), from RADIUS accounting.
        Schema::create('usage_daily', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedBigInteger('download')->default(0);
            $table->unsignedBigInteger('upload')->default(0);
            $table->unique(['customer_id', 'day']);
            // Company totals per day read every customer's row of a few days.
            $table->index('day');
        });

        // The counters of each accounting session when usage was last collected, so only the difference is added.
        Schema::create('radacct_seen', function (Blueprint $table) {
            $table->unsignedBigInteger('radacctid')->primary();
            $table->unsignedBigInteger('input_octets');
            $table->unsignedBigInteger('output_octets');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('radacct_seen');
        Schema::dropIfExists('usage_daily');
    }
};
