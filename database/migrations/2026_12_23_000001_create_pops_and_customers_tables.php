<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('region_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);
            // Starts every customer code at this POP, e.g. MRP-10234.
            $table->string('code', 6)->unique();
            // For the live map.
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->timestamps();

            $table->unique(['region_id', 'name']);
        });

        // Where a main cable from the POP is split into one cable for each home.
        Schema::create('fiber_boxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pop_id')->constrained()->restrictOnDelete();
            $table->string('code', 20)->unique();
            $table->unsignedTinyInteger('ports');
            $table->string('place', 120)->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            // Set right after insert from the POP code and the id; never changes.
            $table->string('code', 20)->nullable()->unique();
            $table->string('name', 100);
            $table->string('phone', 20)->index();
            // Optional; not unique, because one person may have several connections.
            $table->string('email')->nullable()->index();
            // Optional, for My account; the router login is pppoe_password.
            $table->string('password')->nullable();
            $table->string('address', 255);
            // Typed by staff, or where a technician stood when finishing a job; for the live map.
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            // Copied from the POP on save, so region scoping is one indexed column.
            $table->foreignId('region_id')->constrained()->restrictOnDelete();
            $table->foreignId('pop_id')->constrained()->restrictOnDelete();
            $table->foreignId('fiber_box_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('fiber_port')->nullable();
            // Metres of cable from the box to the home.
            $table->unsignedSmallInteger('drop_length')->nullable();
            $table->foreignId('package_id')->constrained()->restrictOnDelete();
            $table->foreignId('reseller_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->index();
            // When they were disconnected, for the monthly report; null while they are a customer.
            $table->timestamp('closed_at')->nullable()->index();
            // Used up this month's fair use, so on the slower speed (ApplyFairUse).
            $table->boolean('over_fair_use')->default(false);
            $table->string('connection_type', 20)->default('pppoe');
            // PPPoE customers sign in with these; DHCP customers are known by their router's MAC.
            $table->string('pppoe_username', 32)->nullable()->unique();
            $table->text('pppoe_password')->nullable(); // encrypted
            $table->string('mac_address', 17)->nullable()->unique();
            $table->text('nid')->nullable(); // encrypted
            // KYC images: encrypted files on the private disk.
            $table->string('nid_front')->nullable();
            $table->string('nid_back')->nullable();
            $table->string('photo')->nullable();
            $table->timestamp('kyc_verified_at')->nullable();
            $table->foreignId('kyc_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['fiber_box_id', 'fiber_port']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
        Schema::dropIfExists('fiber_boxes');
        Schema::dropIfExists('pops');
    }
};
