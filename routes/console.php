<?php

use App\Actions\Backup\CreateBackup;
use App\Actions\Backup\RestoreBackup;
use App\Actions\Billing\BillingAccess;
use App\Actions\Billing\CompleteCheckout;
use App\Actions\Billing\IssueInvoice;
use App\Actions\Network\CheckRouter;
use App\Actions\Network\CheckUpstreamLinks;
use App\Actions\Network\DetectOutages;
use App\Actions\Radius\DeleteOldRecords;
use App\Actions\Radius\SyncRadiusLogin;
use App\Actions\Sms\SendSms;
use App\Actions\StaticIps\ReleaseStaticIp;
use App\Actions\Usage\ApplyFairUse;
use App\Actions\Usage\CollectUsage;
use App\Enums\CheckoutStatus;
use App\Enums\CustomerStatus;
use App\Enums\InvoiceStatus;
use App\Enums\SettingGroup;
use App\Enums\SmsEvent;
use App\Models\Checkout;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\IpBlock;
use App\Models\Package;
use App\Models\PaymentMethod;
use App\Models\Router;
use App\Models\StaticIp;
use App\Payments\GatewayError;
use App\Payments\Gateways;
use App\Support\BillingCalendar;
use App\Support\Isolated;
use App\Support\Settings;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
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

// withoutOverlapping(minutes): a run that was killed (a restart, a power cut) blocks the next ones no longer than this.

// shortcut: routers are checked one after another (up to ~11 s each when down); move each check to a queued job once there are more than ~20 routers.
Artisan::command('routers:check', function (CheckRouter $check, CheckUpstreamLinks $links) {
    Router::query()->orderBy('id')->each(function (Router $router) use ($check, $links) {
        Isolated::run($router, function () use ($router, $check, $links) {
            // The list may be minutes old: staff can have changed the address since.
            $router->refresh();
            $error = $check->handle($router);
            $links->handle($router);
            $this->line("{$router->name}: ".($error ?? $router->status->label()));
        });
    });
})->purpose('Check the health of every router and its upstream links');

Schedule::command('routers:check')->everyThirtySeconds()->withoutOverlapping(10);

// Opens and closes night boost windows: new logins and online sessions get the boosted speed, then the normal one.
Artisan::command('bandwidth:night-boost', function (SyncRadiusLogin $radius) {
    Package::query()->where('night_boost', true)->each(function (Package $package) use ($radius) {
        Isolated::run($package, fn () => $radius->updateSpeed($package));
    });
})->purpose('Apply night boost speeds as windows open and close');

Schedule::command('bandwidth:night-boost')->everyMinute()->withoutOverlapping(10);

// Bills active customers whose paid time runs out within IssueInvoice::DAYS_BEFORE days, and new ones.
Artisan::command('billing:invoice', function (IssueInvoice $issue, BillingCalendar $calendar) {
    if (! $calendar->isDaytime()) {
        return;
    }

    $soon = $calendar->today()->addDays(IssueInvoice::DAYS_BEFORE)->toDateString();
    $issued = 0;

    Customer::query()
        ->where('status', CustomerStatus::Active)
        ->where(fn ($query) => $query->whereNull('expires_at')->orWhereDate('expires_at', '<=', $soon))
        ->with('package', 'staticIp')
        ->chunkById(500, function ($customers) use ($issue, &$issued) {
            foreach ($customers as $customer) {
                $issued += Isolated::run($customer, fn () => $issue->handle($customer)) ? 1 : 0;
            }
        });

    $this->info("{$issued} invoices issued.");
})->purpose('Issue bills for the next period');

// One SMS per bill, Settings › Billing rules "reminder days" before it is due.
Artisan::command('billing:remind', function (BillingCalendar $calendar, SendSms $sms, Settings $settings) {
    if (! $calendar->isDaytime()) {
        return;
    }

    $days = (int) $settings->get(SettingGroup::Billing)['reminder_days'];

    // 0 is off, not "on the due date".
    if ($days === 0) {
        return;
    }

    $by = $calendar->today()->addDays($days)->toDateString();

    Invoice::query()
        ->where('status', InvoiceStatus::Unpaid)
        ->whereNull('reminded_at')
        ->whereDate('due_at', '<=', $by)
        ->whereHas('customer', fn ($query) => $query->where('status', CustomerStatus::Active))
        ->with('customer.package')
        ->chunkById(500, function ($invoices) use ($sms) {
            foreach ($invoices as $invoice) {
                // The SMS leaves after the commit, so a reminder that could not be marked as sent is not sent every hour.
                Isolated::run($invoice, fn () => DB::transaction(function () use ($invoice, $sms) {
                    $sms->handle($invoice->customer, SmsEvent::DueReminder, [
                        'amount' => SendSms::amount($invoice->total),
                        'due_date' => $invoice->due_at->format('j M'),
                    ]);
                    $invoice->forceFill(['reminded_at' => now()])->save();
                }));
            }
        });
})->purpose('Remind customers of bills coming due');

// Suspends customers with a bill past its grace days, and gives up the static IP
// of anyone suspended for IpBlock::KEEP_SUSPENDED_DAYS.
Artisan::command('billing:suspend', function (BillingAccess $access, ReleaseStaticIp $release) {
    Invoice::query()
        ->where('status', InvoiceStatus::Unpaid)
        ->whereDate('due_at', '<=', $access->graceEndedFor())
        ->whereHas('customer', fn ($query) => $query->where('status', CustomerStatus::Active))
        ->with('customer.package')
        ->chunkById(500, function ($invoices) use ($access) {
            foreach ($invoices as $invoice) {
                Isolated::run($invoice, fn () => $access->suspend($invoice->customer, $invoice));
            }
        });

    StaticIp::query()
        ->whereHas('customer', fn ($query) => $query
            ->where('status', CustomerStatus::Suspended)
            ->where('suspended_at', '<=', now()->subDays(IpBlock::KEEP_SUSPENDED_DAYS)))
        ->with('customer')
        ->each(function (StaticIp $staticIp) use ($release) {
            Isolated::run($staticIp, fn () => $release->handle($staticIp));
        });
})->purpose('Suspend customers past their grace days');

Schedule::command('billing:invoice')->hourly()->withoutOverlapping(120);
Schedule::command('billing:remind')->hourly()->withoutOverlapping(120);
// The company's day starts at local midnight; at :05 past each hour, the first run of the new day suspends.
Schedule::command('billing:suspend')->hourlyAt(5)->withoutOverlapping(120);

// Settles online payments whose customer never came back from the gateway: the
// gateway is asked, and CompleteCheckout credits or fails them as usual.
Artisan::command('payments:recheck', function (Gateways $gateways, CompleteCheckout $complete) {
    Checkout::query()
        ->where('status', CheckoutStatus::Pending)
        ->whereNull('gateway_payment_id')
        ->where('created_at', '<=', now()->subHour())
        ->update(['status' => CheckoutStatus::Failed, 'failure' => __('The payment was not started.')]);

    Checkout::query()
        ->where('status', CheckoutStatus::Pending)
        ->whereNotNull('gateway_payment_id')
        ->whereBetween('created_at', [now()->subDays(3), now()->subMinutes(20)])
        ->each(function (Checkout $checkout) use ($gateways, $complete) {
            Isolated::run($checkout, function () use ($checkout, $gateways, $complete) {
                try {
                    $input = $gateways->for($checkout->gateway)->resultInput($checkout, PaymentMethod::for($checkout->gateway));
                    $complete->handle($checkout, $input);
                } catch (GatewayError $e) {
                    $this->warn("{$checkout->reference}: {$e->getMessage()}");
                }
            });
        });
})->purpose('Settle online payments whose callback never arrived');

Schedule::command('payments:recheck')->everyTenMinutes()->withoutOverlapping(30);

// Customers' daily usage, from the 5-minute accounting updates routers send to RADIUS, and the speed it leaves them.
Artisan::command('usage:collect', function (CollectUsage $collect, ApplyFairUse $fairUse) {
    $this->info($collect->handle().' sessions with new traffic.');
    $this->info($fairUse->handle().' customers reached or got back their fair use.');
})->purpose('Add new traffic from RADIUS accounting to customers\' daily usage and apply fair use');

Schedule::command('usage:collect')->everyFiveMinutes()->withoutOverlapping(30);

// Groups of customers who lost their connection together, for the dashboard and the live map.
Artisan::command('network:outages', function (DetectOutages $detect) {
    $this->info($detect->handle().' open outages.');
})->purpose('Find POPs where most customers went offline together');

Schedule::command('network:outages')->everyMinute()->withoutOverlapping(10);

Artisan::command('radius:clean', function (DeleteOldRecords $delete) {
    $this->info($delete->handle().' old connection records deleted.');
})->purpose('Delete connection records older than RADIUS_KEEP_DAYS');

// After the nightly backup, so the last copy of a deleted record is in it.
Schedule::command('radius:clean')->dailyAt('03:30')->timezone('Asia/Dhaka')->onOneServer()->withoutOverlapping(120);

Artisan::command('backup:run', function (CreateBackup $backup) {
    $this->info('Stored backup '.$backup->handle().'.');
})->purpose('Store an encrypted backup of the database and uploaded files');

// 02:30 in Bangladesh, the quietest hour. On one server only: each would store the same data.
Schedule::command('backup:run')->dailyAt('02:30')->timezone('Asia/Dhaka')->onOneServer()->withoutOverlapping(300);

Artisan::command('backup:restore {name : Such as 2026-12-22-203000} {--database= : Restore only the database, into this empty one, to test a backup}', function (RestoreBackup $restore, string $name, ?string $database = null) {
    $restore->handle($name, $database);
    $this->info('Restored.');
})->purpose('Restore a backup into an empty database and storage folder');

// Shown on the dashboard when it stops: without the scheduler no bills, suspensions or router checks happen.
Schedule::call(fn () => Cache::forever('schedule:last', now()->timestamp))->everyMinute()->name('schedule:last');
