<?php

use App\Actions\Radius\SyncRadiusLogin;
use App\Models\Customer;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Rebuilds every customer's RADIUS rows: run after the first deploy or an import, or to repair them.
Artisan::command('radius:sync', function (SyncRadiusLogin $radius) {
    $count = 0;

    Customer::query()->with('package')->chunkById(500, function ($customers) use ($radius, &$count) {
        DB::transaction(fn () => $customers->each(fn (Customer $customer) => $radius->handle($customer)));
        $count += $customers->count();
    });

    $this->info("RADIUS rows rebuilt for {$count} customers.");
})->purpose('Rebuild the RADIUS login of every customer');
