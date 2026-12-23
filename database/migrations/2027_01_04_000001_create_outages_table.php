<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pop_id')->constrained();
            // Customers online just before, and how many of them dropped.
            $table->unsignedInteger('online_before');
            $table->unsignedInteger('dropped');
            $table->timestamp('started_at');
            // Null while it lasts.
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->index(['pop_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outages');
    }
};
