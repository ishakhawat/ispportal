<?php

namespace Tests\Feature\Portal;

use App\Actions\Network\ReadLiveSpeed;
use App\Actions\Radius\SyncRadiusLogin;
use App\Enums\CustomerStatus;
use App\Enums\PackageStatus;
use App\Enums\PackageType;
use App\Jobs\UpdateLiveSessions;
use App\Models\Customer;
use App\Models\InvoiceLine;
use App\Models\Package;
use App\Models\Pop;
use App\Models\Region;
use App\Models\Router;
use App\Support\UsageHistory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UsageAndUpgradeTest extends TestCase
{
    use RefreshDatabase;

    private Package $package;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2027-01-17 10:00', 'Asia/Dhaka'));
        $this->package = Package::factory()->create(['name' => 'Home 20', 'type' => PackageType::Home, 'price' => 100000, 'download_kbps' => 20000, 'upload_kbps' => 20000]);
        $this->customer = Customer::factory()->create([
            'pop_id' => Pop::factory()->create()->id,
            'package_id' => $this->package->id,
            'pppoe_username' => 'rahim',
            'expires_at' => '2027-02-01',
        ]);
        $this->actingAs($this->customer, 'customer');
    }

    public function test_usage_adds_only_new_traffic_and_puts_it_on_the_day_it_was_seen()
    {
        $session = $this->accounting('rahim', input: 100, output: 1000);
        $this->accounting('someone-else', input: 5, output: 5);

        $this->artisan('usage:collect');
        $this->artisan('usage:collect');
        $this->assertSame([['2027-01-17', 1000, 100]], $this->daily());

        // Next day, the same session goes on: only the difference counts.
        $this->travel(1)->days();
        DB::table('radacct')->where('radacctid', $session)->update(['acctinputoctets' => 150, 'acctoutputoctets' => 1700]);
        $this->artisan('usage:collect');
        $this->assertSame([['2027-01-17', 1000, 100], ['2027-01-18', 700, 50]], $this->daily());

        // The router started counting again from zero.
        DB::table('radacct')->where('radacctid', $session)->update(['acctinputoctets' => 10, 'acctoutputoctets' => 20, 'acctstoptime' => now()]);
        $this->artisan('usage:collect');
        $this->assertSame([['2027-01-17', 1000, 100], ['2027-01-18', 720, 60]], $this->daily());

        // A finished session's counters are forgotten and never counted again.
        $this->travel(3)->days();
        $this->artisan('usage:collect');
        $this->artisan('usage:collect');
        $this->assertSame([['2027-01-17', 1000, 100], ['2027-01-18', 720, 60]], $this->daily());
    }

    public function test_a_username_typed_with_capitals_still_counts()
    {
        // MySQL compares usernames without case, as FreeRADIUS sees them; SQLite has to be told.
        Schema::table('radacct', fn (Blueprint $table) => $table->string('username', 64)->collation('nocase')->change());
        $this->accounting('Rahim', input: 100, output: 1000);

        $this->artisan('usage:collect');

        $this->assertSame([['2027-01-17', 1000, 100]], $this->daily());
    }

    public function test_old_connection_records_are_deleted_and_live_or_recent_ones_kept()
    {
        config(['services.network.keep_records_days' => 400]);
        $session = fn (string $name, array $values) => DB::table('radacct')->where('radacctid', $this->accounting($name, 1, 1))->update($values);
        $session('old', ['acctstarttime' => now()->subDays(402), 'acctstoptime' => now()->subDays(401)]);
        $session('recent', ['acctstarttime' => now()->subDays(402), 'acctstoptime' => now()->subDays(399)]);
        $session('lost', ['acctstarttime' => now()->subDays(500), 'acctupdatetime' => now()->subDays(401)]);
        $session('live', ['acctstarttime' => now()->subDays(500), 'acctupdatetime' => now()]);
        $this->artisan('usage:collect');
        $this->assertSame(2, DB::table('radacct_seen')->count());
        DB::table('radpostauth')->insert([['username' => 'old', 'authdate' => now()->subDays(401)], ['username' => 'recent', 'authdate' => now()->subDays(399)]]);

        $this->artisan('radius:clean')->assertSuccessful();

        $this->assertSame(['recent', 'live'], DB::table('radacct')->orderBy('radacctid')->pluck('username')->all());
        $this->assertSame(['recent'], DB::table('radpostauth')->pluck('username')->all());
        $this->assertSame(1, DB::table('radacct_seen')->count());
    }

    public function test_usage_is_shown_per_day_week_and_month()
    {
        // Saturday 16 January 2027 starts this week; the 15th belongs to the one before.
        foreach (['2027-01-17' => 5, '2027-01-16' => 7, '2027-01-15' => 11, '2026-12-31' => 100, '2025-01-01' => 999] as $day => $bytes) {
            DB::table('usage_daily')->insert(['customer_id' => $this->customer->id, 'day' => $day, 'download' => $bytes, 'upload' => 1]);
        }

        $periods = app(UsageHistory::class)->periods($this->customer);
        $this->assertCount(30, $periods['daily']);
        $this->assertSame(['label' => '17 Jan', 'download' => 5, 'upload' => 1], $periods['daily'][29]);
        $this->assertSame(['label' => '16 Jan', 'download' => 12, 'upload' => 2], $periods['weekly'][11]);
        $this->assertSame(['label' => '9 Jan', 'download' => 11, 'upload' => 1], $periods['weekly'][10]);
        $this->assertSame(['label' => 'Jan 2027', 'download' => 23, 'upload' => 3], $periods['monthly'][11]);
        $this->assertSame(['label' => 'Dec 2026', 'download' => 100, 'upload' => 1], $periods['monthly'][10]);

        $this->get(route('portal.usage'))->assertInertia(fn ($page) => $page->component('portal/Usage')->where('usedThisMonth', 26)->missing('live'));
    }

    public function test_live_speed_comes_from_the_customers_queue_and_spares_the_router()
    {
        Router::factory()->create(['pop_id' => $this->customer->pop_id, 'host' => '10.0.1.1']);
        Http::fake(['10.0.1.1/rest/queue/simple*' => Http::sequence()
            ->push([['rate' => '1200000/18500000']])
            ->push([])
            ->push(null, 500)]);
        $read = fn () => app(ReadLiveSpeed::class)->handle($this->customer);

        // Two pages open cost one read.
        $this->assertSame(['state' => 'online', 'upload' => 1200000, 'download' => 18500000], $read());
        $read();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['name'] === '<pppoe-rahim>');

        $this->travel(3)->seconds();
        $this->assertSame(['state' => 'offline'], $read());

        $this->travel(3)->seconds();
        $this->assertSame(['state' => 'unknown'], $read());
        $this->travel(10)->seconds();
        $read();
        Http::assertSentCount(3);
    }

    public function test_a_customer_upgrades_themselves_and_pays_the_difference_for_the_days_left()
    {
        app(SyncRadiusLogin::class)->handle($this->customer);
        $faster = $this->package(['name' => 'Home 40', 'price' => 162000, 'download_kbps' => 40000, 'upload_kbps' => 40000]);

        $this->get(route('portal.packages'))->assertInertia(fn ($page) => $page->has('upgrades', 1)->where('upgrades.0.id', $faster->id)->whereNot('upgrades.0.extra', null));
        $this->post(route('portal.packages.upgrade', $faster))->assertRedirect(route('portal.packages'))->assertSessionDoesntHaveErrors();
        // A double click changes and charges nothing more.
        $this->post(route('portal.packages.upgrade', $faster))->assertSessionHasErrors('package');

        $this->assertSame($faster->id, $this->customer->refresh()->package_id);
        // 620 Tk more a month, 15 of January's 31 days left.
        $this->assertSame(30000, InvoiceLine::query()->sole()->amount);
        $this->assertStringContainsString('40M/40M', (string) DB::table('radreply')->where('attribute', 'Mikrotik-Rate-Limit')->value('value'));
        Queue::assertPushed(UpdateLiveSessions::class, fn (UpdateLiveSessions $job) => $job->rateLimit !== null);
    }

    public function test_a_customer_cannot_move_to_a_package_that_is_not_their_upgrade()
    {
        $elsewhere = $this->package();
        $elsewhere->regions()->attach(Region::factory()->create());

        $refused = [
            'cheaper' => $this->package(['price' => 50000]),
            'same price' => $this->package(['price' => 100000]),
            'hidden' => $this->package(['status' => PackageStatus::Hidden]),
            'staff only' => $this->package(['self_upgrade' => false]),
            'another kind' => $this->package(['type' => PackageType::Dedicated]),
            'another region' => $elsewhere,
        ];

        $this->get(route('portal.packages'))->assertInertia(fn ($page) => $page->has('upgrades', 0));

        foreach ($refused as $why => $package) {
            $this->post(route('portal.packages.upgrade', $package))->assertSessionHasErrors('package');
            $this->assertSame($this->package->id, $this->customer->refresh()->package_id, $why);
        }

        // An unpaid, suspended customer pays first.
        $this->customer->update(['status' => CustomerStatus::Suspended]);
        $this->post(route('portal.packages.upgrade', $this->package()))->assertSessionHasErrors('package');
        $this->assertSame(0, InvoiceLine::query()->count());
    }

    /** @param  array<string, mixed>  $values */
    private function package(array $values = []): Package
    {
        return Package::factory()->create(['type' => PackageType::Home, 'status' => PackageStatus::Active, 'price' => 200000, 'self_upgrade' => true, ...$values]);
    }

    private function accounting(string $username, int $input, int $output): int
    {
        return DB::table('radacct')->insertGetId([
            'acctsessionid' => $username, 'acctuniqueid' => md5($username), 'username' => $username, 'nasipaddress' => '10.0.1.1',
            'acctstarttime' => now(), 'acctinputoctets' => $input, 'acctoutputoctets' => $output,
        ], 'radacctid');
    }

    /** @return list<array{0: string, 1: int, 2: int}> */
    private function daily(): array
    {
        return array_values(DB::table('usage_daily')->orderBy('day')->get()->map(fn ($row) => [$row->day, (int) $row->download, (int) $row->upload])->all());
    }
}
