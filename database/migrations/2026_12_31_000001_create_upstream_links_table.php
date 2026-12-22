<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Bandwidth we buy (IIG) or get locally (BDIX, caches), and the router port it lands on. */
    public function up(): void
    {
        Schema::create('upstream_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->constrained()->restrictOnDelete();
            $table->string('name', 60)->unique();
            $table->string('type', 10);
            $table->string('provider', 60)->nullable();
            $table->string('interface', 64); // its name on the router, e.g. sfp-sfpplus1
            $table->unsignedInteger('capacity_mbps');
            $table->unsignedInteger('price'); // paisa per Mbps a month
            $table->date('contract_ends_at')->nullable();
            $table->boolean('in_use')->default(true);
            // The last check. Rates come from how far the port's byte counters moved since the check before.
            $table->string('status', 10)->default('unknown');
            $table->unsignedBigInteger('download_bps')->nullable();
            $table->unsignedBigInteger('upload_bps')->nullable();
            $table->unsignedBigInteger('rx_bytes')->nullable();
            $table->unsignedBigInteger('tx_bytes')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->unique(['router_id', 'interface']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('upstream_links');
    }
};
