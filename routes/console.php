<?php

use App\Actions\Billing\IssueInvoice;
use App\Actions\Network\CheckRouter;
use App\Actions\Radius\SyncRadiusLogin;
use App\Enums\CustomerStatus;
use App\Models\Customer;
use App\Models\Package;
use App\Models\Router;
use App\Support\BillingCalendar;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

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

// shortcut: routers are checked one after another (up to ~11 s each when down); move each check to a queued job once there are more than ~20 routers.
Artisan::command('routers:check', function (CheckRouter $check) {
    Router::query()->orderBy('id')->each(function (Router $router) use ($check) {
        $error = $check->handle($router);
        $this->line("{$router->name}: ".($error ?? $router->status->label()));
    });
})->purpose('Check the health of every router');

Schedule::command('routers:check')->everyThirtySeconds()->withoutOverlapping();

// Opens and closes night boost windows: new logins and online sessions get the boosted speed, then the normal one.
Artisan::command('bandwidth:night-boost', function (SyncRadiusLogin $radius) {
    Package::query()->where('night_boost', true)->each(fn (Package $package) => $radius->updateSpeed($package));
})->purpose('Apply night boost speeds as windows open and close');

Schedule::command('bandwidth:night-boost')->everyMinute()->withoutOverlapping();

// Bills active customers whose paid time runs out within IssueInvoice::DAYS_BEFORE days, and new ones.
Artisan::command('billing:invoice', function (IssueInvoice $issue, BillingCalendar $calendar) {
    $soon = $calendar->today()->addDays(IssueInvoice::DAYS_BEFORE)->toDateString();
    $issued = 0;

    Customer::query()
        ->where('status', CustomerStatus::Active)
        ->where(fn ($query) => $query->whereNull('expires_at')->orWhereDate('expires_at', '<=', $soon))
        ->with('package', 'staticIp')
        ->chunkById(500, function ($customers) use ($issue, &$issued) {
            foreach ($customers as $customer) {
                $issued += $issue->handle($customer) ? 1 : 0;
            }
        });

    $this->info("{$issued} invoices issued.");
})->purpose('Issue bills for the next period');

Schedule::command('billing:invoice')->hourly()->withoutOverlapping();
