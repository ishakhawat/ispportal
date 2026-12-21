<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('routers', function (Blueprint $table) {
            $table->string('api', 10)->default('rest')->after('port');
            // Up to two IPv4 addresses, comma separated; null leaves the router's own setting.
            $table->string('dns_servers', 31)->nullable()->after('verify_tls');
        });
    }

    public function down(): void
    {
        Schema::table('routers', function (Blueprint $table) {
            $table->dropColumn(['api', 'dns_servers']);
        });
    }
};
