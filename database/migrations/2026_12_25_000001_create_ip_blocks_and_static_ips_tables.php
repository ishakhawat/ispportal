<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A public IPv4 block routed to one router; customers at that router's POP rent addresses from it.
        Schema::create('ip_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->constrained()->restrictOnDelete();
            $table->string('network', 15)->unique();
            $table->unsignedTinyInteger('prefix');
            $table->string('upstream', 60)->nullable();
            $table->unsignedInteger('price'); // paisa a month, the default for new assignments
            $table->timestamps();
        });

        // One row per address ever handed out. ip is unique, so one address can never be on two customers.
        Schema::create('static_ips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ip_block_id')->constrained()->restrictOnDelete();
            $table->string('ip', 15)->unique();
            $table->foreignId('customer_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->unsignedInteger('price'); // paisa a month
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('static_ips');
        Schema::dropIfExists('ip_blocks');
    }
};
