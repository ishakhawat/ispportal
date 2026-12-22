<?php

namespace Tests\Feature\Customers;

use App\Actions\Customers\SaveCustomer;
use App\Actions\Packages\SavePackage;
use App\Enums\BoostNights;
use App\Enums\BoostSpeed;
use App\Jobs\UpdateLiveSessions;
use App\Models\Customer;
use App\Models\Package;
use App\Models\Pop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RadiusSyncTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    private Package $package;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pop = Pop::factory()->create(['code' => 'MRP']);
        $this->package = Package::factory()->create(['download_kbps' => 40000, 'upload_kbps' => 20000]);
        $this->manager = $this->staffWithRole('Manager');
    }

    public function test_an_active_pppoe_customer_logs_in_with_their_password_at_package_speed()
    {
        $this->save(['pppoe_password' => 'secret12']);

        // One router at a time, so a login cannot be shared with the neighbours.
        $this->assertSame([['rahim', 'Cleartext-Password', ':=', 'secret12'], ['rahim', 'Simultaneous-Use', ':=', '1']], $this->rows('radcheck'));
        $this->assertSame([['rahim', 'Mikrotik-Rate-Limit', ':=', '20M/40M']], $this->rows('radreply'));
    }

    public function test_a_dhcp_customer_is_known_by_their_mac_and_old_logins_are_removed()
    {
        $customer = $this->save(['connection_type' => 'dhcp', 'pppoe_username' => null, 'mac_address' => '3C:84:6A:12:AB:7F']);

        // Accepted without a password only when it is not a PPP login.
        $this->assertSame([['3C:84:6A:12:AB:7F', 'Framed-Protocol', '!*', 'PPP'], ['3C:84:6A:12:AB:7F', 'Auth-Type', ':=', 'Accept']], $this->rows('radcheck'));

        $this->save(['pppoe_username' => 'rahim2', 'pppoe_password' => 'secret12'], $customer);

        $this->assertSame([['rahim2', 'Cleartext-Password', ':=', 'secret12'], ['rahim2', 'Simultaneous-Use', ':=', '1']], $this->rows('radcheck'));
        $this->assertSame('rahim2', $this->rows('radreply')[0][0]);
    }

    public function test_customers_who_may_not_get_online_have_no_login_and_suspended_ones_are_walled_in()
    {
        $customer = $this->save(['status' => 'pending']);
        $this->assertSame([], $this->rows('radcheck'));

        $this->save(['status' => 'active'], $customer);
        $this->assertCount(2, $this->rows('radcheck'));

        // Suspended customers still log in, slowly and walled in, so they can reach the pay page.
        $this->save(['status' => 'suspended'], $customer);
        $this->assertCount(2, $this->rows('radcheck'));
        $this->assertSame([['rahim', 'Mikrotik-Rate-Limit', ':=', '256k/256k'], ['rahim', 'Mikrotik-Address-List', ':=', 'unpaid']], $this->rows('radreply'));

        foreach ([['status' => 'closed'], ['connection_type' => 'static']] as $change) {
            $this->save([...$change, 'status' => $change['status'] ?? 'active'], $customer);

            $this->assertSame([], $this->rows('radcheck'), json_encode($change));
            $this->assertSame([], $this->rows('radreply'));
        }
    }

    public function test_a_package_speed_change_reaches_only_that_packages_customers()
    {
        $this->save();
        $other = Package::factory()->create(['download_kbps' => 10000, 'upload_kbps' => 10000]);
        $this->save(['pppoe_username' => 'karim', 'package_id' => $other->id]);

        app(SavePackage::class)->handle(['download_kbps' => 60000, 'upload_kbps' => 30000], [], $this->package);

        $this->assertSame(['rahim' => '30M/60M', 'karim' => '10M/10M'], DB::table('radreply')->pluck('value', 'username')->all());
    }

    public function test_the_sync_command_rebuilds_every_customer()
    {
        Customer::factory()->count(2)->create(['pop_id' => $this->pop->id, 'package_id' => $this->package->id]);
        DB::table('radreply')->insert(['customer_id' => Customer::first()->id, 'username' => 'stale', 'attribute' => 'Mikrotik-Rate-Limit', 'value' => '1M/1M']);

        $this->artisan('radius:sync')->expectsOutput('RADIUS rows rebuilt for 2 customers.')->assertSuccessful();

        $this->assertSame(
            Customer::orderBy('id')->pluck('pppoe_username')->all(),
            DB::table('radcheck')->where('attribute', 'Cleartext-Password')->orderBy('customer_id')->pluck('username')->all(),
        );
        $this->assertSame(['20M/40M'], DB::table('radreply')->distinct()->pluck('value')->all());
    }

    public function test_online_customers_are_retuned_or_disconnected_when_their_login_changes()
    {
        $customer = $this->save();
        Queue::fake();

        $this->save(['name' => 'Rahim U.'], $customer);
        Queue::assertNothingPushed();

        $faster = Package::factory()->create(['download_kbps' => 60000, 'upload_kbps' => 30000]);
        $this->save(['package_id' => $faster->id], $customer);
        Queue::assertPushed(UpdateLiveSessions::class, fn (UpdateLiveSessions $job) => $job->usernames === ['rahim'] && $job->rateLimit === '30M/60M');

        $this->save(['package_id' => $faster->id, 'pppoe_username' => 'rahim2'], $customer);
        Queue::assertPushed(UpdateLiveSessions::class, fn (UpdateLiveSessions $job) => $job->usernames === ['rahim'] && $job->rateLimit === null);

        $this->save(['package_id' => $faster->id, 'pppoe_username' => 'rahim2', 'status' => 'suspended'], $customer);
        Queue::assertPushed(UpdateLiveSessions::class, fn (UpdateLiveSessions $job) => $job->usernames === ['rahim2'] && $job->rateLimit === null);
        Queue::assertPushedTimes(UpdateLiveSessions::class, 3);
    }

    public function test_night_boost_switches_speeds_when_the_window_opens_and_closes()
    {
        $this->package->update(['night_boost' => true, 'night_start' => '22:00', 'night_end' => '06:00', 'night_speed' => BoostSpeed::Double, 'night_days' => BoostNights::Every]);
        Carbon::setTestNow('2026-12-21 15:59:00'); // 21:59 in Dhaka
        $this->save();
        Queue::fake();

        $this->artisan('bandwidth:night-boost')->assertSuccessful();
        Queue::assertNothingPushed();

        Carbon::setTestNow('2026-12-21 16:00:00'); // 22:00 in Dhaka
        $this->artisan('bandwidth:night-boost')->assertSuccessful();
        $this->artisan('bandwidth:night-boost')->assertSuccessful();
        $this->assertSame('40M/80M', DB::table('radreply')->value('value'));
        Queue::assertPushedTimes(UpdateLiveSessions::class, 1);

        Carbon::setTestNow('2026-12-22 00:00:00'); // 06:00 in Dhaka
        $this->artisan('bandwidth:night-boost')->assertSuccessful();
        $this->assertSame('20M/40M', DB::table('radreply')->value('value'));
        Queue::assertPushed(UpdateLiveSessions::class, fn (UpdateLiveSessions $job) => $job->rateLimit === '20M/40M');
    }

    /**
     * Saves through the same action the admin form uses, with validated-looking values.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function save(array $overrides = [], ?Customer $customer = null): Customer
    {
        [$saved] = app(SaveCustomer::class)->handle([
            'name' => 'Rahim Uddin',
            'phone' => '01711000000',
            'address' => 'House 12, Road 5',
            'pop_id' => $this->pop->id,
            'package_id' => $this->package->id,
            'status' => 'active',
            'connection_type' => 'pppoe',
            'pppoe_username' => 'rahim',
            'mac_address' => null,
            ...$overrides,
        ], [], null, $this->manager, $customer);

        return $saved;
    }

    /** @return list<list<string>> */
    private function rows(string $table): array
    {
        return DB::table($table)->orderBy('id')->get()
            ->map(fn ($row) => [$row->username, $row->attribute, $row->op, $row->value])
            ->all();
    }
}
