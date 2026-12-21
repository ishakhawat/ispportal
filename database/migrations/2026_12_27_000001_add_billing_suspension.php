<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable()->after('expires_at')->index();
            // Suspended by the billing job, so a payment restores them; staff suspensions stay.
            $table->boolean('suspended_unpaid')->default(false)->after('suspended_at');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->timestamp('reminded_at')->nullable()->after('paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('reminded_at'));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn(['suspended_at', 'suspended_unpaid']));
    }
};
