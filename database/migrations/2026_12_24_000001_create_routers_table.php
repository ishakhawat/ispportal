<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('routers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pop_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);
            $table->string('connection', 10)->default('lan'); // RouterConnection
            // Where the portal reaches it, following the connection: private, WireGuard or public IPv4.
            $table->string('host', 253)->unique();
            $table->unsignedSmallInteger('port')->default(443);
            $table->string('username', 64);
            $table->text('password'); // encrypted
            $table->text('radius_secret'); // encrypted
            $table->boolean('verify_tls')->default(false);
            // The certificate it showed first (PEM). The portal sends its password to no other.
            $table->text('certificate')->nullable();
            $table->string('wireguard_key', 44)->nullable(); // its public key; the private one stays on the router
            // Last health check.
            $table->string('status', 20)->default('unknown');
            $table->string('problem')->nullable(); // why it could not be read
            $table->string('version', 40)->nullable();
            $table->string('model', 60)->nullable();
            $table->unsignedTinyInteger('cpu_load')->nullable();
            $table->unsignedInteger('sessions')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });

        // FreeRADIUS 3 clients table (read_clients = yes). router_id is ours; FreeRADIUS ignores it.
        Schema::create('nas', function (Blueprint $table) {
            $table->increments('id');
            $table->foreignId('router_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->string('nasname', 128)->index();
            $table->string('shortname', 32)->nullable();
            $table->string('type', 30)->default('other');
            $table->integer('ports')->nullable();
            $table->string('secret', 60)->default('secret');
            $table->string('server', 64)->nullable();
            $table->string('community', 50)->nullable();
            $table->string('description', 200)->default('RADIUS Client');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nas');
        Schema::dropIfExists('routers');
    }
};
