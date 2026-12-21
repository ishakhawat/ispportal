<?php

namespace Tests\Feature\Customers;

use App\Actions\Customers\SaveCustomer;
use App\Actions\Packages\SavePackage;
use App\Models\Customer;
use App\Models\Package;
use App\Models\Pop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

        $this->assertSame([['rahim', 'Cleartext-Password', ':=', 'secret12']], $this->rows('radcheck'));
        $this->assertSame([['rahim', 'Mikrotik-Rate-Limit', ':=', '20M/40M']], $this->rows('radreply'));
    }

    public function test_a_dhcp_customer_is_known_by_their_mac_and_old_logins_are_removed()
    {
        $customer = $this->save(['connection_type' => 'dhcp', 'pppoe_username' => null, 'mac_address' => '3C:84:6A:12:AB:7F']);

        $this->assertSame([['3C:84:6A:12:AB:7F', 'Auth-Type', ':=', 'Accept']], $this->rows('radcheck'));

        $this->save(['pppoe_username' => 'rahim2', 'pppoe_password' => 'secret12'], $customer);

        $this->assertSame([['rahim2', 'Cleartext-Password', ':=', 'secret12']], $this->rows('radcheck'));
        $this->assertSame('rahim2', $this->rows('radreply')[0][0]);
    }

    public function test_customers_who_may_not_get_online_have_no_login()
    {
        $customer = $this->save(['status' => 'pending']);
        $this->assertSame([], $this->rows('radcheck'));

        $this->save(['status' => 'active'], $customer);
        $this->assertCount(1, $this->rows('radcheck'));

        foreach ([['status' => 'suspended'], ['status' => 'closed'], ['connection_type' => 'static']] as $change) {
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
            DB::table('radcheck')->orderBy('customer_id')->pluck('username')->all(),
        );
        $this->assertSame(['20M/40M'], DB::table('radreply')->distinct()->pluck('value')->all());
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
