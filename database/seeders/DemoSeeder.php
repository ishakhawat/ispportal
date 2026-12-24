<?php

namespace Database\Seeders;

use App\Actions\Billing\AddWalletEntry;
use App\Actions\Billing\RecordPayment;
use App\Actions\Customers\SaveCustomer;
use App\Actions\Network\DetectOutages;
use App\Actions\Network\SaveRouter;
use App\Actions\Network\SaveUpstreamLink;
use App\Actions\Packages\SavePackage;
use App\Actions\Packages\UpgradePackage;
use App\Actions\StaticIps\AssignStaticIp;
use App\Actions\StaticIps\SaveIpBlock;
use App\Actions\Support\OpenTicket;
use App\Actions\Support\ReplyToTicket;
use App\Actions\Usage\ApplyFairUse;
use App\Enums\AfterLimit;
use App\Enums\BillingCycle;
use App\Enums\BoostNights;
use App\Enums\BoostSpeed;
use App\Enums\CheckoutStatus;
use App\Enums\ConnectionType;
use App\Enums\CustomerStatus;
use App\Enums\FieldJobStatus;
use App\Enums\FieldJobType;
use App\Enums\InvoiceStatus;
use App\Enums\PackageStatus;
use App\Enums\PackageType;
use App\Enums\PaymentGateway;
use App\Enums\RouterStatus;
use App\Enums\SettingGroup;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Enums\UpstreamStatus;
use App\Enums\UpstreamType;
use App\Enums\WalletEntryKind;
use App\Models\Checkout;
use App\Models\Customer;
use App\Models\FiberBox;
use App\Models\FieldJob;
use App\Models\Invoice;
use App\Models\IpBlock;
use App\Models\Package;
use App\Models\Pop;
use App\Models\Region;
use App\Models\Role;
use App\Models\Router;
use App\Models\Setting;
use App\Models\User;
use App\Support\BillingCalendar;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A small made-up ISP to try every screen with: development only. It moves the clock
 * through the last months and runs the app's own billing each day, so bills, payments
 * and suspensions are what the real jobs would have made.
 */
class DemoSeeder extends Seeder
{
    /** Every demo sign-in, staff and customer, uses this. */
    public const PASSWORD = 'password';

    /** The customer with a bill to pay, usage, tickets and a password. */
    public const PHONE = '01700000001';

    /** The customer who used up this month's fair use. */
    public const HEAVY_PHONE = '01700000011';

    private const FIRST_NAMES = ['Rahim', 'Nusrat', 'Kamal', 'Farzana', 'Tanvir', 'Sadia', 'Imran', 'Mitu', 'Shafiq', 'Rumana', 'Arif', 'Lamia'];

    private const LAST_NAMES = ['Uddin', 'Akter', 'Hossain', 'Islam', 'Ahmed', 'Khatun', 'Chowdhury'];

    /** @var array<int, string> customer id => prompt, late or unpaid (never pays the newest bill) */
    private array $habits = [];

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Demo data is for development only: its passwords are public.');
        }

        if (Customer::query()->exists() || Pop::query()->exists()) {
            $this->command?->warn('Demo data skipped: this database already has areas or customers.');

            return;
        }

        $this->call([RegionSeeder::class, RoleSeeder::class]);

        // No SMS and no calls to the made-up routers.
        $queue = config('queue.default');
        config(['queue.connections.null' => ['driver' => 'null'], 'queue.default' => 'null']);

        try {
            DB::transaction(function () {
                $staff = $this->staff();
                Auth::setUser($staff['Owner']);
                $this->settings();
                $packages = $this->packages();
                $this->network();
                $this->history($staff, $packages);
                $this->tickets($staff['Support agent']);
                $this->usage();
                $this->places();
                $this->sessions();
                $this->jobs($staff);
                $this->wallet($staff);
                $this->refundDue();
            });
        } finally {
            Date::setTestNow();
            Auth::forgetUser();
            config(['queue.default' => $queue]);
        }

        $this->command?->info('Demo sign-ins are listed in README.md, "Demo data".');
    }

    /** @return array<string, User> by role name */
    private function staff(): array
    {
        $dhaka = Region::query()->where('code', 'DHA')->value('id');
        $staff = [];

        foreach ([
            ['Owner', 'Test User', 'test'],
            ['Manager', 'Mahbub Manager', 'manager'],
            ['Billing officer', 'Bina Billing', 'billing'],
            ['Support agent', 'Sumon Support', 'support'],
            ['NOC engineer', 'Nasir Noc', 'noc'],
            ['Field technician', 'Faruk Field', 'field'],
            ['Cash collector', 'Kabir Cash', 'cash'],
            ['Reseller', 'Rina Reseller', 'reseller'],
        ] as [$role, $name, $mailbox]) {
            $staff[$role] = User::query()->firstOrCreate(['email' => "{$mailbox}@example.com"], ['name' => $name, 'password' => self::PASSWORD]);
            $staff[$role]->forceFill([
                'role_id' => Role::query()->where('name', $role)->firstOrFail()->id,
                'region_id' => in_array($role, ['Support agent', 'Field technician', 'Cash collector'], true) ? $dhaka : null,
                'email_verified_at' => now(),
            ])->save();
        }

        return $staff;
    }

    private function settings(): void
    {
        $settings = app(Settings::class);

        foreach ([
            [SettingGroup::Company, ['name' => 'Sabiha IT', 'legal_name' => 'Sabiha IT', 'address' => 'House 1, Road 1, Mirpur, Dhaka', 'phone' => '09600000000', 'email' => 'help@example.com', 'website' => 'https://example.com']],
            // Bills fall on different days, so there is always one due, overdue and paid to look at.
            [SettingGroup::Billing, ['cycle' => BillingCycle::Anniversary->value, 'late_fee' => 5000, 'reconnection_fee' => 10000]],
            [SettingGroup::Tax, ['vat_enabled' => true, 'vat_rate' => 500, 'prices_include_vat' => true]],
            [SettingGroup::Network, ['portal_address' => '10.255.0.5']],
        ] as [$group, $values]) {
            if (! Setting::query()->where('group', $group)->exists()) {
                $settings->put($group, $values);
            }
        }
    }

    /** @return array<string, Package> by name */
    private function packages(): array
    {
        $save = app(SavePackage::class);
        $sylhet = Region::query()->where('code', 'SYL')->firstOrFail()->id;
        $nightBoost = ['night_boost' => true, 'night_start' => '00:00', 'night_end' => '08:00', 'night_speed' => BoostSpeed::Double, 'night_days' => BoostNights::Every];
        $packages = [];

        foreach ([
            ['Home 10M', PackageType::Home, 10, 500, []],
            ['Home 20M', PackageType::Home, 20, 800, ['burst_kbps' => 30000, 'burst_seconds' => 10, ...$nightBoost]],
            ['Home 40M', PackageType::Home, 40, 1200, ['fair_use_gb' => 400, 'after_limit' => AfterLimit::HalfSpeed, ...$nightBoost]],
            ['Home 15M Sylhet', PackageType::Home, 15, 600, []],
            ['Business 50M', PackageType::Business, 50, 3500, []],
            ['Business 100M', PackageType::Business, 100, 6000, []],
            ['Dedicated 100M', PackageType::Dedicated, 100, 25000, ['self_upgrade' => false]],
            ['Hotspot 5M', PackageType::Hotspot, 5, 300, []],
            ['Staff 20M', PackageType::Home, 20, 100, ['status' => PackageStatus::Hidden, 'self_upgrade' => false]],
            ['Home 5M (old)', PackageType::Home, 5, 400, ['status' => PackageStatus::Archived, 'self_upgrade' => false]],
        ] as [$name, $type, $mbps, $taka, $extra]) {
            $packages[$name] = $save->handle([
                'name' => $name,
                'type' => $type,
                'status' => PackageStatus::Active,
                'download_kbps' => $mbps * 1000,
                'upload_kbps' => $mbps * 1000,
                'price' => $taka * 100,
                'reseller_price' => $taka * 80,
                ...$extra,
            ], $name === 'Home 15M Sylhet' ? [$sylhet] : []);
        }

        return $packages;
    }

    /** Two IIG links, one of them down and up for renewal, BDIX and a cache. */
    private function upstream(Router $router): void
    {
        $save = app(SaveUpstreamLink::class);

        foreach ([
            ['IIG link A', UpstreamType::Iig, 2000, 25000, 200, UpstreamStatus::Up, 1640, 210],
            ['IIG link B', UpstreamType::Iig, 2000, 24000, 12, UpstreamStatus::Down, 0, 0],
            ['BDIX', UpstreamType::Bdix, 1000, 3000, null, UpstreamStatus::Up, 460, 95],
            ['Video cache', UpstreamType::Cache, 3000, 0, null, UpstreamStatus::Up, 1740, 60],
        ] as $i => [$name, $type, $capacity, $price, $days, $status, $down, $up]) {
            $save->handle([
                'router_id' => $router->id,
                'name' => $name,
                'type' => $type,
                'provider' => $type === UpstreamType::Iig ? 'Demo IIG' : null,
                'interface' => 'sfp-sfpplus'.($i + 1),
                'capacity_mbps' => $capacity,
                'price' => $price,
                'contract_ends_at' => $days === null ? null : now()->addDays($days)->toDateString(),
                'in_use' => true,
            ])->forceFill(['status' => $status, 'download_bps' => $down * 1_000_000, 'upload_bps' => $up * 1_000_000, 'checked_at' => now()])->save();
        }
    }

    private function network(): void
    {
        $saveRouter = app(SaveRouter::class);
        $saveBlock = app(SaveIpBlock::class);

        foreach ([
            ['DHA', 'Mirpur', 'MRP', RouterStatus::Online, 23, 23.8069, 90.3687],
            ['DHA', 'Uttara', 'UTR', RouterStatus::HighLoad, 91, 23.8759, 90.3795],
            ['CTG', 'Agrabad', 'AGB', RouterStatus::Online, 35, 22.3252, 91.8123],
            ['SYL', 'Zindabazar', 'ZBR', RouterStatus::Unreachable, null, 24.8949, 91.8687],
        ] as $i => [$region, $name, $code, $status, $cpu, $latitude, $longitude]) {
            $pop = Pop::query()->create(['region_id' => Region::query()->where('code', $region)->firstOrFail()->id, 'name' => $name, 'code' => $code, 'latitude' => $latitude, 'longitude' => $longitude]);

            $router = $saveRouter->handle([
                'pop_id' => $pop->id,
                'name' => "{$code}-BRAS-1",
                'host' => '10.255.'.($i + 1).'.1',
                'port' => 443,
                'api' => 'rest',
                'username' => 'portal',
                'password' => Str::random(20),
                'verify_tls' => false,
            ]);
            $router->forceFill([
                'status' => $status,
                'cpu_load' => $cpu,
                'sessions' => $cpu === null ? null : 180 + $cpu,
                'version' => '7.20 (stable)',
                'model' => 'CCR2116-12G-4S+',
                'checked_at' => now(),
            ])->save();

            // Documentation addresses (RFC 5737), never a real block.
            if ($i < 2) {
                $saveBlock->handle(['router_id' => $router->id, 'network' => ['203.0.113.0', '198.51.100.0'][$i], 'prefix' => 27, 'upstream' => 'Demo IIG', 'price' => 50000]);
            }

            if ($code === 'MRP') {
                $this->upstream($router);
            }
        }
    }

    /**
     * Customers join, get bills, pay (or not) and are suspended, one day at a time up to yesterday.
     *
     * @param  array<string, User>  $staff
     * @param  array<string, Package>  $packages
     */
    private function history(array $staff, array $packages): void
    {
        $today = app(BillingCalendar::class)->today();
        $joining = collect($this->people($today))->groupBy(fn (array $person): string => $person['joined']->toDateString());
        $day = CarbonImmutable::parse((string) $joining->keys()->min(), $today->getTimezone());

        for (; $day->lessThan($today); $day = $day->addDay()) {
            Date::setTestNow($day->setTime(0, 5));
            Auth::forgetUser();
            Artisan::call('billing:suspend');

            Date::setTestNow($day->setTime(10, 0));
            foreach ($joining->get($day->toDateString(), []) as $person) {
                $this->join($person, $packages, $staff[$person['seller'] ?? 'Owner']);
            }
            Auth::forgetUser();
            Artisan::call('billing:invoice');

            Date::setTestNow($day->setTime(15, 0));
            $this->pay($day, $today, $staff['Billing officer']);

            if ($day->equalTo($today->subDays(9))) {
                $this->changes($staff['Manager'], $packages);
            }
        }

        Date::setTestNow();
    }

    /**
     * The first ones have a story each (README.md lists them); the rest fill the lists.
     *
     * @return list<array<string, mixed>>
     */
    private function people(CarbonImmutable $today): array
    {
        // Joined on the day of the month that makes the newest bill due in this many days.
        $due = fn (int $days) => $today->addDays($days)->subMonthsNoOverflow(3);

        $people = [
            ['phone' => self::PHONE, 'name' => 'Karim Ahmed', 'email' => 'customer@example.com', 'package' => 'Home 20M', 'joined' => $due(3), 'habit' => 'unpaid', 'password' => true],
            ['phone' => '01700000002', 'name' => 'Salma Begum (home)', 'email' => 'salma@example.com', 'package' => 'Home 40M', 'joined' => $due(20), 'password' => true],
            ['phone' => '01700000002', 'name' => 'Salma Begum (shop)', 'email' => 'salma@example.com', 'package' => 'Business 50M', 'joined' => $due(18), 'password' => true, 'static_ip' => true],
            ['phone' => '01700000003', 'name' => 'Jamal Mia', 'package' => 'Home 10M', 'joined' => $due(-8), 'habit' => 'unpaid', 'password' => true],
            ['phone' => '01700000004', 'name' => 'Nadia Rahman', 'package' => 'Home 10M', 'joined' => $due(12)],
            ['phone' => '01700000005', 'name' => 'Overdue Omar', 'package' => 'Home 20M', 'joined' => $due(-2), 'habit' => 'unpaid', 'password' => true],
            ['phone' => '01700000006', 'name' => 'Upgrade Upoma', 'package' => 'Home 10M', 'joined' => $due(15), 'password' => true],
            ['phone' => '01700000007', 'name' => 'Closed Kader', 'package' => 'Home 10M', 'joined' => $due(10)],
            ['phone' => '01700000008', 'name' => 'Held Habib', 'package' => 'Home 10M', 'joined' => $due(10)],
            ['phone' => '01700000009', 'name' => 'Pending Parvin', 'package' => 'Home 20M', 'joined' => $today->subDay(), 'status' => CustomerStatus::Pending],
            ['phone' => '01700000010', 'name' => 'City Clinic', 'package' => 'Dedicated 100M', 'joined' => $due(14), 'connection' => ConnectionType::Static, 'static_ip' => true],
            ['phone' => self::HEAVY_PHONE, 'name' => 'Heavy Hasan', 'package' => 'Home 40M', 'joined' => $due(16), 'password' => true],
        ];

        for ($i = 0; $i < 36; $i++) {
            $people[] = [
                'phone' => sprintf('0170000%04d', 100 + $i),
                'name' => self::FIRST_NAMES[$i % 12].' '.self::LAST_NAMES[$i % 7],
                'package' => ['Home 10M', 'Home 20M', 'Home 40M', 'Business 50M'][$i % 4],
                'joined' => $today->subDays(6 + $i * 2),
                'habit' => $i % 9 === 0 ? 'late' : ($i % 7 === 0 ? 'unpaid' : 'prompt'),
                'connection' => $i % 8 === 5 ? ConnectionType::Dhcp : ConnectionType::Pppoe,
                'seller' => $i % 6 === 0 ? 'Reseller' : 'Owner',
            ];
        }

        return $people;
    }

    /**
     * @param  array<string, mixed>  $person
     * @param  array<string, Package>  $packages
     */
    private function join(array $person, array $packages, User $seller): void
    {
        Auth::setUser($seller);
        $number = (int) substr($person['phone'], -4);
        $pops = Pop::query()->orderBy('id')->get();
        // Those with a story are all in Mirpur, where support and static IPs are.
        $pop = $number < 100 ? $pops[0] : $pops[$number % $pops->count()];
        $connection = $person['connection'] ?? ConnectionType::Pppoe;

        [$customer] = app(SaveCustomer::class)->handle([
            'name' => $person['name'],
            'phone' => $person['phone'],
            'email' => $person['email'] ?? null,
            'address' => 'House '.($number % 90 + 1).', Road '.($number % 12 + 1).", {$pop->name}",
            'pop_id' => $pop->id,
            'package_id' => $packages[$person['package']]->id,
            'status' => $person['status'] ?? CustomerStatus::Active,
            'connection_type' => $connection->value,
            'mac_address' => $connection === ConnectionType::Dhcp ? sprintf('02:00:00:00:%02X:%02X', intdiv($number, 256), $number % 256) : null,
        ], [], null, $seller);

        if ($person['password'] ?? false) {
            $customer->forceFill(['password' => self::PASSWORD])->save();
        }

        if ($person['static_ip'] ?? false) {
            $block = IpBlock::query()->orderBy('id')->firstOrFail();
            app(AssignStaticIp::class)->handle($customer, $block, null, $block->price);
        }

        $this->habits[$customer->id] = $person['habit'] ?? 'prompt';
    }

    private function pay(CarbonImmutable $day, CarbonImmutable $today, User $cashier): void
    {
        $record = app(RecordPayment::class);
        $methods = [PaymentGateway::Bkash, PaymentGateway::Cash, PaymentGateway::Nagad, PaymentGateway::SslCommerz];

        foreach (Invoice::query()->where('status', InvoiceStatus::Unpaid)->with('customer')->get() as $invoice) {
            $habit = $this->habits[$invoice->customer_id];
            $pays = match ($habit) {
                // Two days after the suspension, which puts them back online.
                'late' => $day->toDateString() >= $invoice->due_at->addDays(7)->toDateString(),
                'unpaid' => $invoice->created_at->lessThan($today->subDays(27)),
                default => $day->toDateString() >= $invoice->created_at->addDays($invoice->id % 3)->toDateString(),
            };

            if (! $pays) {
                continue;
            }

            $method = $methods[$invoice->id % 4];
            $cash = $method === PaymentGateway::Cash;
            $record->handle($invoice, $method, $cash ? 'Office counter' : 'DEMO'.$invoice->id, $cash ? $cashier : null, $cash ? null : "{$method->value}:DEMO{$invoice->id}");
        }
    }

    /**
     * What staff and customers did nine days ago.
     *
     * @param  array<string, Package>  $packages
     */
    private function changes(User $manager, array $packages): void
    {
        $customer = fn (string $phone) => Customer::query()->where('phone', $phone)->firstOrFail();
        app(UpgradePackage::class)->handle($customer('01700000006'), $packages['Home 20M']);

        Auth::setUser($manager);
        foreach (['01700000007' => [CustomerStatus::Closed, 'Moved to another city'], '01700000008' => [CustomerStatus::Suspended, 'Asked for a break']] as $phone => [$status, $reason]) {
            $person = $customer((string) $phone);
            app(SaveCustomer::class)->handle(['pop_id' => $person->pop_id, 'status' => $status], [], $reason, $manager, $person);
        }
    }

    private function tickets(User $support): void
    {
        $open = app(OpenTicket::class);
        $reply = app(ReplyToTicket::class);

        foreach ([
            [self::PHONE, 50, TicketCategory::SlowInternet, 'The internet is slow every evening after 8.', 'We moved you to a less busy line. Is it better now?', false],
            [self::PHONE, 700, TicketCategory::Billing, 'I paid by bKash but the bill still shows unpaid.', 'It arrived and the bill is paid. Thank you!', true],
            ['01700000006', 3, TicketCategory::NoInternet, 'No internet since this morning. The red light on the box is blinking.', null, false],
            ['01700000004', 26, TicketCategory::StaticIp, 'I need a static IP for my cameras.', null, false],
            ['01700000005', 30, TicketCategory::Other, 'Can you move my line to another room?', 'Yes. Our technician will call you today.', false],
        ] as [$phone, $hoursAgo, $category, $question, $answer, $closed]) {
            $asked = CarbonImmutable::now()->subHours($hoursAgo);
            Date::setTestNow($asked);
            $ticket = $open->handle(Customer::query()->where('phone', $phone)->firstOrFail(), $category, $question);

            if ($answer) {
                Date::setTestNow($asked->addMinutes(40));
                $reply->handle($ticket, $answer, $support);
            }

            if ($closed) {
                $ticket->update(['status' => TicketStatus::Closed]);
            }

            Date::setTestNow();
        }
    }

    /** Daily traffic from the day each customer joined until today, or until they went offline. */
    private function usage(): void
    {
        $today = app(BillingCalendar::class)->today();
        $timezone = $today->getTimezone();

        foreach (Customer::query()->with('package')->whereNotIn('status', [CustomerStatus::Pending, CustomerStatus::Closed])->get() as $customer) {
            $end = $customer->suspended_at?->toImmutable()->setTimezone($timezone)->startOfDay() ?? $today;
            $rows = [];

            for ($day = $customer->created_at->toImmutable()->setTimezone($timezone)->startOfDay(); $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
                // Up to about 14 GB a day on 20 Mbps, more on Fridays and Saturdays.
                $megabytes = $customer->package->download_kbps / 1000 * (200 + ($customer->id * 37 + $day->dayOfYear * 53) % 350) * ($day->isFriday() || $day->isSaturday() ? 1.3 : 1);
                $rows[] = [
                    'customer_id' => $customer->id,
                    'day' => $day->toDateString(),
                    'download' => (int) ($megabytes * 1_000_000),
                    'upload' => (int) ($megabytes * 120_000),
                ];
            }

            if ($customer->phone === self::HEAVY_PHONE) {
                $rows[array_key_last($rows)]['download'] = 420 * Package::GB;
            }

            DB::table('usage_daily')->insert($rows);
        }

        app(ApplyFairUse::class)->handle();
    }

    /** Four fiber boxes around each POP with the homes near them, for the live map. One in nine has no box yet. */
    private function places(): void
    {
        foreach (Pop::query()->with('customers')->get() as $pop) {
            $boxes = [];

            foreach (['Pole beside the mosque', 'Corner of the market', 'School gate', 'Behind the clinic'] as $i => $place) {
                $boxes[] = FiberBox::query()->create([
                    'pop_id' => $pop->id,
                    'code' => "{$pop->code}-B".($i + 1),
                    'ports' => 8,
                    'place' => $place,
                    'latitude' => round($pop->latitude + sin($i * 1.7 + 0.6) * 0.0045, 6),
                    'longitude' => round($pop->longitude + cos($i * 1.7 + 0.6) * 0.006, 6),
                ]);
            }

            foreach ($pop->customers->values() as $n => $customer) {
                $box = $boxes[$n % 4];
                $angle = $n * 2.4;
                $far = 0.0009 + $n % 3 * 0.0004;
                $connected = $n % 9 !== 8 && $customer->status !== CustomerStatus::Closed;
                $customer->forceFill([
                    'latitude' => round($box->latitude + sin($angle) * $far, 6),
                    'longitude' => round($box->longitude + cos($angle) * $far, 6),
                    'fiber_box_id' => $connected ? $box->id : null,
                    'fiber_port' => $connected ? intdiv($n, 4) + 1 : null,
                    'drop_length' => $connected ? 110 + $n % 3 * 45 : null,
                ])->saveQuietly();
            }
        }
    }

    /** @param  array<string, User>  $staff */
    private function jobs(array $staff): void
    {
        $dhaka = Customer::query()->where('region_id', $staff['Field technician']->region_id)->where('status', CustomerStatus::Active)->orderBy('id')->limit(3)->get();
        $pending = Customer::query()->where('phone', '01700000009')->firstOrFail();

        foreach ([
            [$pending, FieldJobType::Installation, FieldJobStatus::Open, 1, 'Third floor, call before you come.', null],
            [$dhaka[0], FieldJobType::Repair, FieldJobStatus::Open, -1, 'Internet drops when it rains.', null],
            [$dhaka[1], FieldJobType::Other, FieldJobStatus::Open, null, 'Move the router to another room.', null],
            [$dhaka[2], FieldJobType::Repair, FieldJobStatus::Done, -4, 'No light on the box.', 'Changed the power adapter.'],
        ] as [$customer, $type, $status, $days, $note, $result]) {
            FieldJob::query()->create([
                'customer_id' => $customer->id,
                'type' => $type,
                'status' => $status,
                'assigned_to' => $days === null ? null : $staff['Field technician']->id,
                'created_by' => $staff['Support agent']->id,
                'due_on' => $days === null ? null : now()->addDays($days)->toDateString(),
                'note' => $note,
                'result' => $result,
                'finished_at' => $result ? now()->addDays((int) $days) : null,
            ]);
        }
    }

    /** @param  array<string, User>  $staff */
    private function wallet(array $staff): void
    {
        app(AddWalletEntry::class)->handle($staff['Reseller']->id, WalletEntryKind::TopUp, 500000, $staff['Billing officer'], null, null, 'DEMO-TOPUP-1');
    }

    /** Two in three active customers are online now, except on box MRP-B4 and in Zindabazar, which has an outage; the demo routers send no accounting of their own. */
    private function sessions(): void
    {
        $online = Customer::query()->where('status', CustomerStatus::Active)->whereNotNull('pppoe_username')->with('pop', 'fiberBox')->orderBy('id')->get()
            ->reject(fn (Customer $customer) => $customer->id % 3 === 0 || $customer->fiberBox?->code === 'MRP-B4');

        DB::table('radacct')->insert($online->map(fn (Customer $customer) => [
            'acctsessionid' => "demo-{$customer->id}",
            'acctuniqueid' => "demo-{$customer->id}",
            'username' => $customer->pppoe_username,
            'acctstarttime' => now()->subHours($customer->id % 48 + 1),
            // Never reported, so they stay online; Zindabazar went quiet 20 minutes ago.
            'acctupdatetime' => $customer->pop->code === 'ZBR' ? now()->subMinutes(20) : null,
        ])->all());
        app(DetectOutages::class)->handle();
    }

    /** Someone paid the same bill twice, so the Billing page has a refund to look at. */
    private function refundDue(): void
    {
        $invoice = Invoice::query()->where('status', InvoiceStatus::Paid)->latest('id')->firstOrFail();

        Checkout::query()->create([
            'reference' => (string) Str::ulid(),
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'gateway' => PaymentGateway::Bkash,
            'amount' => $invoice->total,
            'currency' => $invoice->currency,
            'status' => CheckoutStatus::RefundDue,
            'gateway_txn_id' => 'bkash:DEMOTWICE',
        ]);
    }
}
