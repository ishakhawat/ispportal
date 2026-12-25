<?php

namespace Tests\Feature\Customers;

use App\Models\Customer;
use App\Models\Package;
use App\Models\Pop;
use App\Models\Router;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;

class CustomerImportTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    private Package $package;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pop = Pop::factory()->create();
        $this->package = Package::factory()->create(['name' => 'Home 20M']);
        $this->agent = $this->staffWithRole('Support agent', $this->pop->region);
    }

    public function test_a_spreadsheet_is_checked_then_imported_and_importing_it_again_adds_nobody()
    {
        Customer::factory()->create(['pop_id' => $this->pop->id, 'pppoe_username' => 'karim']);
        $faster = Package::factory()->create(['name' => 'Gamer 60M']);
        $csv = "\u{FEFF}Name,Phone,Address,Username,Password,MAC,Package,Email\n"
            ."Rahim Uddin,01711-000000,House 12 Mirpur,rahim,secret-pass-1,,,Rahim@Example.com\n"
            ."Nusrat Jahan,01819000000,Road 5 Dhanmondi,,,aa-bb-cc-00-11-22,gamer 60m\n"
            ."\n"
            ."Karim Traders,01911000000,Uttara,KARIM,another-pass,,\n"
            ."Bad Phone,12,Somewhere,badphone,secret-pass-2,,\n"
            ."Unknown Package,01511000000,Somewhere,unknownpkg,secret-pass-3,,Platinum\n";

        $this->import($csv, checkOnly: true)->assertSessionHasNoErrors();
        $report = $this->latest();
        $this->assertSame([2, 1, 2, true, 'finished'], [$report['created'], $report['skipped'], $report['failed'], $report['checked'], $report['state']]);
        $this->assertSame([6, 7], array_column($report['rows'], 'line'));
        $this->assertStringContainsString('package', $report['rows'][1]['errors'][0]);
        $this->assertSame(1, Customer::count());

        $this->import($csv);
        $this->assertSame(2, $this->latest()['created']);

        $rahim = Customer::query()->where('pppoe_username', 'rahim')->sole();
        $this->assertSame(['01711000000', 'rahim@example.com', 'secret-pass-1', $this->package->id], [$rahim->phone, $rahim->email, $rahim->pppoe_password, $rahim->package_id]);
        $nusrat = Customer::query()->where('mac_address', 'AA:BB:CC:00:11:22')->sole();
        $this->assertSame(['dhcp', $faster->id], [$nusrat->connection_type->value, $nusrat->package_id]);
        $this->assertSame(2, DB::table('radcheck')->distinct()->count('username'));
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'customer.created')->count());

        $this->import($csv);
        $this->assertSame([0, 3, 2], array_values(Arr::only($this->latest(), ['created', 'skipped', 'failed'])));
        $this->assertSame(3, Customer::count());
    }

    public function test_a_file_without_a_name_heading_or_with_too_many_rows_is_refused()
    {
        $this->actingAs($this->agent)->get(route('admin.customers.import.template'))->assertDownload('customers-import.csv');

        $this->import("phone,address\n01711000000,Mirpur\n")->assertSessionHasErrors('file');
        $this->import("name,phone,address\n".str_repeat("A,01711000000,B\n", 50_001))->assertSessionHasErrors('file');
        // Saved in another encoding: the names would be unreadable.
        $this->import("name,phone,address\nJos\xE9,01711000000,Mirpur\n")->assertSessionHasErrors('file');
        $this->assertSame(0, Customer::count());
    }

    public function test_a_file_may_be_20_mb()
    {
        // Columns the import does not know can make a file large.
        $csv = fn (int $mb) => "name,phone,address,notes\nRahim,01711000000,Mirpur,".str_repeat('x', $mb * 1024 * 1024)."\n";

        $this->import($csv(21))->assertSessionHasErrors('file');
        $this->import($csv(19));
        $this->assertSame(1, $this->latest()['created']);
    }

    public function test_a_large_file_is_imported_in_the_queue_part_by_part()
    {
        config(['queue.default' => 'database', 'cache.default' => 'database']);
        $lines = fn (int $from, int $to) => implode('', array_map(fn (int $n) => "Person {$n},01711000000,Mirpur,person{$n},secret-{$n}-pass\n", range($from, $to)));
        $this->import("name,phone,address,username,password\n".$lines(1, 250))->assertSessionHasNoErrors();

        // Nothing is saved in the request, and the waiting passwords cannot be read.
        $this->assertSame(['running', 250, 0, 0], [...array_values(Arr::only($this->latest(), ['state'])), ...array_values(Arr::only($this->latest(), ['total', 'done', 'created']))]);
        $waiting = fn () => DB::table('cache')->where('key', 'like', '%customer-import:%')->pluck('value');
        $this->assertCount(4, $waiting());
        $this->assertStringNotContainsString('secret-1-pass', $waiting()->implode('').DB::table('jobs')->value('payload'));
        $this->import("name,phone,address\nRahim,01711000000,Mirpur\n")->assertSessionHasErrors('import');

        // The first part breaks once, as when the database is busy, and works the next time.
        $busy = true;
        Customer::creating(function () use (&$busy) {
            if ($busy) {
                $busy = false;
                throw new RuntimeException('Busy.');
            }
        });
        // The second part breaks: its lines are named, nobody of it is saved, and the third still runs.
        $this->artisan('queue:work', ['--once' => true]);
        $this->assertSame([100, 100], [$this->latest()['done'], $this->latest()['created']]);
        Customer::creating(fn (Customer $customer) => $customer->name === 'Person 150' ? throw new RuntimeException('This part broke.') : null);
        Auth::guard('web')->forgetUser();
        $this->artisan('queue:work', ['--stop-when-empty' => true]);

        $report = $this->latest();
        $this->assertSame(['finished', 150, ['102–201']], [$report['state'], $report['created'], $report['lost']]);
        $this->assertSame(150, Customer::count());
        // Only the result is left.
        $this->assertCount(1, $waiting());
        // The activity log names who imported, also for what the queue did.
        $this->assertSame([$this->agent->id], DB::table('audit_logs')->where('action', 'customer.created')->distinct()->pluck('user_id')->all());
    }

    public function test_a_stalled_import_gives_way_to_a_new_one()
    {
        config(['queue.default' => 'database']);
        $csv = fn (string $name) => "name,phone,address,username\n{$name},01711000000,Mirpur,{$name}\n";
        $this->import($csv('first'));
        $this->travel(6)->minutes();
        $this->assertSame('stalled', $this->latest()['state']);

        $this->import($csv('second'))->assertSessionHasNoErrors();
        $this->artisan('queue:work', ['--stop-when-empty' => true]);

        $this->assertSame(['second'], Customer::query()->pluck('pppoe_username')->all());
        $this->assertSame(['finished', 1], [$this->latest()['state'], $this->latest()['created']]);
    }

    public function test_router_logins_become_customers_with_their_own_passwords()
    {
        $router = Router::factory()->create(['pop_id' => $this->pop->id, 'host' => '10.0.1.1', 'name' => 'NAS-01']);
        Http::fake(['10.0.1.1/rest/ppp/secret*' => Http::response([
            ['.id' => '*1', 'name' => 'rahim', 'password' => 'rahim-pass', 'profile' => '20M', 'comment' => 'Rahim Uddin 01711000000', 'disabled' => 'false'],
            ['.id' => '*2', 'name' => 'nophone', 'password' => 'nophone-pass', 'profile' => '20M', 'comment' => 'No Phone', 'disabled' => 'false'],
            ['.id' => '*3', 'name' => 'hidden', 'profile' => '20M', 'comment' => '01811000000', 'disabled' => 'false'],
            ['.id' => '*4', 'name' => 'shila', 'password' => 'shila-pass', 'profile' => 'old-10M', 'comment' => '01911000000 - Shila', 'disabled' => 'true'],
        ])]);

        $this->actingAs($this->agent)
            ->get(route('admin.customers.import', ['router' => $router->id]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('router.logins', 4)
                ->where('router.hidden_passwords', 1)
                ->where('router.profiles', [['name' => '20M', 'logins' => 3], ['name' => 'old-10M', 'logins' => 1]]));

        $send = fn () => $this->actingAs($this->agent)
            ->post(route('admin.customers.import.router', $router), ['packages' => ['20M' => $this->package->id, 'old-10M' => $this->package->id], 'check_only' => 0]);

        $send();
        $report = $this->latest();
        $this->assertSame([2, 2], [$report['created'], $report['failed']]);
        $this->assertStringContainsString('sensitive policy', implode(' ', $report['rows'][1]['errors']));

        $rahim = Customer::query()->where('pppoe_username', 'rahim')->sole();
        $this->assertSame(['Rahim Uddin', '01711000000', 'rahim-pass', 'active'], [$rahim->name, $rahim->phone, $rahim->pppoe_password, $rahim->status->value]);
        $shila = Customer::query()->where('pppoe_username', 'shila')->sole();
        $this->assertSame(['Shila', 'pending'], [$shila->name, $shila->status->value]);
        $this->assertFalse(Customer::query()->where('pppoe_username', 'hidden')->exists());

        $send();
        $this->assertSame([0, 2], [$this->latest()['created'], $this->latest()['skipped']]);
    }

    public function test_every_profile_needs_a_package_and_staff_who_cannot_add_customers_cannot_import()
    {
        $router = Router::factory()->create(['pop_id' => $this->pop->id]);
        Http::fake();

        $this->actingAs($this->agent)
            ->post(route('admin.customers.import.router', $router), ['packages' => ['20M' => '']])
            ->assertSessionHasErrors('packages.20M');
        Http::assertNothingSent();

        $technician = $this->staffWithRole('Field technician', $this->pop->region);
        $this->actingAs($technician)->get(route('admin.customers.import'))->assertForbidden();
        $this->actingAs($technician)->post(route('admin.customers.import.csv'))->assertForbidden();
    }

    public function test_a_reseller_cannot_read_the_logins_of_a_company_router()
    {
        $router = Router::factory()->create(['pop_id' => $this->pop->id]);
        Http::fake();

        $this->actingAs($this->staffWithRole('Reseller', $this->pop->region))
            ->get(route('admin.customers.import'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('routers', []));
        $this->get(route('admin.customers.import', ['router' => $router->id]))->assertNotFound();
        $this->post(route('admin.customers.import.router', $router), ['packages' => ['20M' => $this->package->id]])->assertForbidden();
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), $router->host));
    }

    /** @return array<string, mixed> what the import page shows of the latest import */
    private function latest(): array
    {
        return $this->actingAs($this->agent)->get(route('admin.customers.import'))->inertiaProps('import');
    }

    private function import(string $csv, bool $checkOnly = false): TestResponse
    {
        return $this->actingAs($this->agent)
            ->from(route('admin.customers.import'))
            ->post(route('admin.customers.import.csv'), [
                'file' => UploadedFile::fake()->createWithContent('customers.csv', $csv),
                'pop_id' => $this->pop->id,
                'package_id' => $this->package->id,
                'status' => 'active',
                'check_only' => $checkOnly ? 1 : 0,
            ]);
    }
}
