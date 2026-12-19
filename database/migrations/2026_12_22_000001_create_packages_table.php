<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('type', 20);
            $table->string('status', 20)->index();
            // Speeds in kbps, so fractional Mbps (e.g. 7.5M) never round.
            $table->unsignedInteger('download_kbps');
            $table->unsignedInteger('upload_kbps');
            $table->unsignedInteger('burst_kbps')->nullable();
            $table->unsignedSmallInteger('burst_seconds')->nullable();
            $table->boolean('night_boost')->default(false);
            $table->time('night_start')->nullable();
            $table->time('night_end')->nullable();
            $table->string('night_speed', 5)->nullable();
            $table->string('night_days', 10)->nullable();
            // Money in paisa.
            $table->unsignedBigInteger('price');
            $table->unsignedBigInteger('reseller_price')->nullable();
            $table->unsignedInteger('fair_use_gb')->nullable();
            $table->string('after_limit', 10)->nullable();
            $table->boolean('self_upgrade')->default(true);
            $table->timestamps();
        });

        // No rows means the package is offered in every region.
        Schema::create('package_region', function (Blueprint $table) {
            $table->foreignId('package_id')->constrained()->cascadeOnDelete();
            $table->foreignId('region_id')->constrained()->restrictOnDelete();
            $table->primary(['package_id', 'region_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('package_region');
        Schema::dropIfExists('packages');
    }
};
