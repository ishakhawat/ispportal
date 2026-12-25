<?php

namespace Tests\Feature\Customers;

use App\Enums\AuditAction;
use App\Enums\Currency;
use App\Enums\CustomerStatus;
use App\Enums\PackageStatus;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Pop;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerManagementTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->pop = Pop::factory()->create(['code' => 'MRP']);
        $this->package = Package::factory()->create(['price' => 100000]);
    }

    public function test_only_billing_staff_say_a_new_customer_has_already_paid()
    {
        $form = [...$this->form(), 'status' => 'active', 'paid_until' => now()->addMonths(6)->toDateString()];

        $this->actingAs($this->staffWithRole('Reseller', $this->pop->region));
        $this->get(route('admin.customers.create'))->assertInertia(fn ($page) => $page->where('canSetPaidUntil', false));
        $this->post(route('admin.customers.store'), $form)->assertSessionHasErrors('paid_until');
        $this->assertDatabaseCount('customers', 0);

        $this->actingAs($this->staffWithRole('Manager'));
        $this->get(route('admin.customers.create'))->assertInertia(fn ($page) => $page->where('canSetPaidUntil', true));
        $this->post(route('admin.customers.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame($form['paid_until'], AuditLog::query()->where('action', AuditAction::CustomerCreated)->sole()->after['paid_until']);
    }

    public function test_pages_that_list_staff_ask_the_database_the_same_number_of_times_for_any_number_of_staff()
    {
        $customer = Customer::factory()->create(['pop_id' => $this->pop->id, 'region_id' => $this->pop->region_id, 'package_id' => $this->package->id]);
        $manager = $this->staffWithRole('Manager');
        $queries = function (string $url) use ($manager): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($manager->fresh())->get($url)->assertOk();

            return count(DB::getQueryLog());
        };
        $urls = [route('admin.customers.show', $customer), route('admin.staff.index')];
        $this->staffWithRole('Field technician', $this->pop->region);
        $queries($urls[0]); // the first request also fills caches
        $before = array_map($queries, $urls);

        User::factory()->count(10)->staff(Role::query()->where('name', 'Field technician')->sole(), $this->pop->region)->create();

        $this->assertSame($before, array_map($queries, $urls));
    }

    public function test_one_loaded_record_follows_the_same_scope_as_the_lists()
    {
        $reseller = $this->staffWithRole('Reseller', $this->pop->region);
        $staff = [$reseller, $this->staffWithRole('Manager'), $this->staffWithRole('Support agent', $this->pop->region), $this->staffWithRole('Support agent', Region::factory()->create()), $this->staffWithRole('Support agent')];
        $customers = [
            Customer::factory()->create(['pop_id' => $this->pop->id, 'region_id' => $this->pop->region_id, 'reseller_id' => $reseller->id]),
            Customer::factory()->create(['pop_id' => $this->pop->id, 'region_id' => $this->pop->region_id]),
        ];

        foreach ($staff as $viewer) {
            foreach ([...$customers, ...$staff] as $record) {
                $this->assertSame($record::visibleTo($viewer)->whereKey($record->id)->exists(), $record->isVisibleTo($viewer));
            }
        }
    }

    /** @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return [
            'name' => 'Rahim Uddin',
            'phone' => '01711-000 000',
            'address' => 'House 12, Road 5, Mirpur 10',
            'pop_id' => $this->pop->id,
            'package_id' => $this->package->id,
            'status' => 'active',
            'connection_type' => 'pppoe',
            'pppoe_username' => ' Rahim.MRP ',
            'pppoe_password' => '',
            'nid' => '',
            ...$overrides,
        ];
    }

    public function test_a_manager_adds_a_customer_with_a_made_up_router_password_shown_once()
    {
        $response = $this->actingAs($this->staffWithRole('Manager'))
            ->post(route('admin.customers.store'), $this->form())
            ->assertSessionHasNoErrors();

        $customer = Customer::sole();
        $response->assertRedirect(route('admin.customers.show', $customer));

        $this->assertSame('MRP-'.(10000 + $customer->id), $customer->code);
        $this->assertSame($this->pop->region_id, $customer->region_id);
        $this->assertSame('01711000000', $customer->phone);
        $this->assertSame('rahim.mrp', $customer->pppoe_username);
        $this->assertSame(10, strlen($customer->pppoe_password));
        // Flashed for the next page only, so staff can hand it over once.
        $this->assertStringContainsString($customer->pppoe_password, (string) json_encode(session()->all()));

        // Stored encrypted, and the log says only that it changed.
        $this->assertNotSame($customer->pppoe_password, DB::table('customers')->value('pppoe_password'));
        $log = AuditLog::where('action', AuditAction::CustomerCreated)->sole();
        $this->assertSame(__('(changed)'), $log->after['router_password']);
        $this->assertStringNotContainsString($customer->pppoe_password, (string) json_encode($log->after));
    }

    public function test_staff_set_change_and_clear_the_email_a_customer_signs_in_with()
    {
        $this->actingAs($this->staffWithRole('Manager'));
        // MySQL finds rahim@… when asked for rahím@…, so only plain letters are allowed.
        $this->post(route('admin.customers.store'), $this->form(['email' => 'rahím@example.com']))->assertSessionHasErrors('email');
        $this->post(route('admin.customers.store'), $this->form(['email' => ' Rahim@Example.com ']))->assertSessionHasNoErrors();

        $customer = Customer::sole();
        $this->assertSame('rahim@example.com', $customer->email);
        $this->get(route('admin.customers.show', $customer))->assertInertia(fn ($page) => $page->where('customer.email', 'rahim@example.com'));
        $this->get(route('admin.customers.index', ['search' => 'rahim@ex']))->assertInertia(fn ($page) => $page->has('customers.data', 1));

        $this->put(route('admin.customers.update', $customer), $this->form(['email' => '']))->assertSessionHasNoErrors();
        $this->assertNull($customer->refresh()->email);
        $this->assertSame('rahim@example.com', AuditLog::where('action', AuditAction::CustomerUpdated)->sole()->before['email'] ?? null);
    }

    public function test_staff_set_change_and_clear_where_the_home_is()
    {
        $this->actingAs($this->staffWithRole('Manager'))->post(route('admin.customers.store'), $this->form(['latitude' => '23.8042', 'longitude' => '90.3667']))->assertSessionHasNoErrors();
        $customer = Customer::sole();
        $place = fn () => [$customer->refresh()->latitude, $customer->longitude];
        $save = fn (?string $latitude, ?string $longitude) => $this->put(route('admin.customers.update', $customer), $this->form(['latitude' => $latitude, 'longitude' => $longitude]));
        $this->assertSame([23.8042, 90.3667], $place());

        $this->get(route('admin.customers.edit', $customer))->assertInertia(fn (Assert $page) => $page->where('customer.latitude', 23.8042)->where('customer.longitude', 90.3667));

        $save('near the market', '90.3667')->assertSessionHasErrors('latitude');
        $save('95.1', '90.3667')->assertSessionHasErrors('latitude');
        $save('', '90.3667')->assertSessionHasErrors('latitude');
        $save('23.8042', '')->assertSessionHasErrors('longitude');

        // Saved without the boxes: kept.
        $this->put(route('admin.customers.update', $customer), $this->form())->assertSessionHasNoErrors();
        $this->assertSame([23.8042, 90.3667], $place());

        $save('23.8759', '90.3795')->assertSessionHasNoErrors();
        $this->assertSame([23.8759, 90.3795], $place());
        $this->assertSame(23.8759, AuditLog::latest('id')->first()->after['latitude']);

        $save('', '')->assertSessionHasNoErrors();
        $this->assertSame([null, null], $place());
    }

    public function test_a_blank_username_becomes_the_customer_id()
    {
        $manager = $this->staffWithRole('Manager');
        // Someone already took the name the next customer would get.
        Customer::factory()->create(['pppoe_username' => 'mrp'.(10000 + 2)]);

        $this->actingAs($manager)
            ->post(route('admin.customers.store'), $this->form(['pppoe_username' => '']))
            ->assertSessionHasNoErrors();

        $customer = Customer::latest('id')->first();
        $this->assertSame('mrp'.(10000 + $customer->id).'-2', $customer->pppoe_username);
    }

    public function test_dhcp_customers_are_known_by_their_routers_mac_and_have_no_pppoe_login()
    {
        $manager = $this->staffWithRole('Manager');

        $this->actingAs($manager)
            ->post(route('admin.customers.store'), $this->form(['connection_type' => 'dhcp']))
            ->assertSessionHasErrors('mac_address');

        $this->actingAs($manager)
            ->post(route('admin.customers.store'), $this->form(['connection_type' => 'dhcp', 'mac_address' => 'zz-12']))
            ->assertSessionHasErrors(['mac_address' => __('A MAC address has 12 letters and digits, e.g. 3C:84:6A:12:AB:7F.')]);

        $this->actingAs($manager)
            ->post(route('admin.customers.store'), $this->form(['connection_type' => 'dhcp', 'mac_address' => '3c84.6a12.ab7f', 'pppoe_password' => 'ignored1']))
            ->assertSessionHasNoErrors();

        $customer = Customer::sole();
        $this->assertSame('3C:84:6A:12:AB:7F', $customer->mac_address);
        $this->assertNull($customer->pppoe_username);
        $this->assertNull($customer->pppoe_password);

        // One router, one customer.
        $this->actingAs($manager)
            ->post(route('admin.customers.store'), $this->form(['connection_type' => 'dhcp', 'mac_address' => '3c-84-6a-12-ab-7f']))
            ->assertSessionHasErrors('mac_address');
    }

    public function test_switching_a_dhcp_customer_to_pppoe_makes_up_a_login_and_drops_the_mac()
    {
        $customer = Customer::factory()->create([
            'pop_id' => $this->pop->id, 'package_id' => $this->package->id, 'code' => 'MRP-10500',
            'connection_type' => 'dhcp', 'mac_address' => '3C:84:6A:12:AB:7F', 'pppoe_username' => null, 'pppoe_password' => null,
        ]);

        $this->actingAs($this->staffWithRole('Manager'))
            ->put(route('admin.customers.update', $customer), $this->form(['pppoe_username' => '', 'mac_address' => '3C:84:6A:12:AB:7F']))
            ->assertSessionHasNoErrors();

        $customer->refresh();
        $this->assertSame('mrp10500', $customer->pppoe_username);
        $this->assertSame(10, strlen((string) $customer->pppoe_password));
        $this->assertNull($customer->mac_address);
    }

    public function test_a_blank_password_and_nid_keep_the_saved_ones()
    {
        $customer = Customer::factory()->create(['pop_id' => $this->pop->id, 'package_id' => $this->package->id, 'pppoe_password' => 'secret123', 'nid' => '1234567890']);

        $this->actingAs($this->staffWithRole('Manager'))
            ->put(route('admin.customers.update', $customer), $this->form(['pppoe_username' => $customer->pppoe_username]))
            ->assertSessionHasNoErrors();

        $customer->refresh();
        $this->assertSame('secret123', $customer->pppoe_password);
        $this->assertSame('1234567890', $customer->nid);
        $this->assertArrayNotHasKey('router_password', AuditLog::where('action', AuditAction::CustomerUpdated)->sole()->after);
    }

    public function test_bad_details_are_refused()
    {
        Customer::factory()->create(['pppoe_username' => 'taken']);

        $this->actingAs($this->staffWithRole('Manager'))
            ->post(route('admin.customers.store'), $this->form([
                'phone' => '12',
                'pppoe_username' => 'taken',
                'pppoe_password' => 'has space',
                'nid' => '12345',
                'status' => 'suspended',
            ]))
            ->assertSessionHasErrors(['phone', 'pppoe_username', 'pppoe_password', 'nid', 'status']);

        $this->assertSame(1, Customer::count());
    }

    public function test_the_package_must_be_offered_in_the_pops_region_and_not_archived()
    {
        $manager = $this->staffWithRole('Manager');
        $elsewhere = Package::factory()->create();
        $elsewhere->regions()->attach(Region::factory()->create());
        $archived = Package::factory()->create(['status' => PackageStatus::Archived]);

        foreach ([$elsewhere, $archived] as $package) {
            $this->actingAs($manager)
                ->post(route('admin.customers.store'), $this->form(['package_id' => $package->id]))
                ->assertSessionHasErrors('package_id');
        }

        $this->assertSame(0, Customer::count());
    }

    public function test_moving_to_a_cheaper_package_needs_a_reason_that_is_logged()
    {
        $customer = Customer::factory()->create(['pop_id' => $this->pop->id, 'package_id' => $this->package->id]);
        $cheaper = Package::factory()->create(['name' => 'Basic 10M', 'price' => 60000]);
        $manager = $this->staffWithRole('Manager');
        $form = $this->form(['pppoe_username' => $customer->pppoe_username, 'package_id' => $cheaper->id]);

        $this->actingAs($manager)->put(route('admin.customers.update', $customer), $form)
            ->assertSessionHasErrors('reason');

        $this->actingAs($manager)->put(route('admin.customers.update', $customer), [...$form, 'reason' => 'Asked to save money'])
            ->assertSessionHasNoErrors();

        $log = AuditLog::where('action', AuditAction::CustomerUpdated)->sole();
        $this->assertSame('Basic 10M', $log->after['package']);
        $this->assertSame('Asked to save money', $log->after['reason']);
    }

    public function test_only_roles_with_suspend_access_suspend_or_restore()
    {
        $reseller = $this->staffWithRole('Reseller', $this->pop->region);
        $customer = Customer::factory()->create(['pop_id' => $this->pop->id, 'package_id' => $this->package->id, 'reseller_id' => $reseller->id]);
        $form = $this->form(['pppoe_username' => $customer->pppoe_username, 'status' => 'suspended']);

        $this->actingAs($reseller)->put(route('admin.customers.update', $customer), $form)
            ->assertSessionHasErrors('status');

        $this->actingAs($this->staffWithRole('Support agent', $this->pop->region))
            ->put(route('admin.customers.update', $customer), $form)
            ->assertSessionHasNoErrors();

        $this->assertSame(CustomerStatus::Suspended, $customer->refresh()->status);
    }

    public function test_the_list_says_who_owes_what_only_to_staff_who_may_see_bills()
    {
        // Already the 21st in Dhaka: days are counted there, not in UTC.
        $this->travelTo(CarbonImmutable::parse('2027-01-21 01:00', 'Asia/Dhaka'));
        $customer = fn (string $name, array $values = []) => Customer::factory()->create(['name' => $name, 'pop_id' => $this->pop->id, ...$values]);
        $bill = fn (Customer $customer, string $due) => Invoice::query()->create(['customer_id' => $customer->id, 'period_start' => $due, 'period_end' => '2027-02-28', 'due_at' => $due, 'currency' => Currency::Bdt, 'subtotal' => 80000, 'vat' => 0, 'total' => 80000]);
        $bill($customer('Late'), '2027-01-20');
        $bill($customer('Today'), '2027-01-21');
        $bill($customer('Soon'), '2027-01-23');
        $customer('Paid', ['expires_at' => '2027-02-10']);
        $customer('New', ['expires_at' => null]);

        $rows = fn (string $role) => collect($this->actingAs($this->staffWithRole($role, $this->pop->region))->get(route('admin.customers.index'))->assertOk()->inertiaProps('customers.data'))->pluck('bill', 'name');
        $bills = $rows('Billing officer');

        $this->assertSame([
            'Late' => '৳800, 1 day late',
            'Today' => '৳800, due today',
            'Soon' => '৳800, due in 2 days',
            'Paid' => 'Paid until 10 Feb 2027',
            'New' => 'No bill yet',
        ], $bills->map(fn (array $bill) => $bill['label'])->reverse()->all());
        $this->assertSame('danger', $bills['Late']['tone']);
        $this->assertSame([null], $rows('NOC engineer')->unique()->values()->all());
    }

    public function test_the_details_page_says_how_the_line_is_what_is_owed_and_what_they_asked()
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-21 12:00', 'Asia/Dhaka'));
        $customer = Customer::factory()->create(['pop_id' => $this->pop->id, 'expires_at' => '2027-01-15']);
        DB::table('radacct')->insert(['acctuniqueid' => 'gone', 'username' => $customer->pppoe_username, 'acctstarttime' => now()->subDay(), 'acctupdatetime' => now()->subHours(2), 'acctstoptime' => now()->subHours(2)]);
        Invoice::query()->create(['customer_id' => $customer->id, 'period_start' => '2027-01-15', 'period_end' => '2027-02-15', 'due_at' => '2027-01-15', 'currency' => Currency::Bdt, 'subtotal' => 80000, 'vat' => 0, 'total' => 80000]);
        $customer->tickets()->create(['category' => 'billing', 'status' => 'closed', 'last_message_at' => now()->subDays(3)]);
        $customer->tickets()->create(['category' => 'no_internet', 'status' => 'open', 'last_message_at' => now()->subHour()])->messages()->create(['body' => "The red\nlight is on"]);
        Customer::factory()->create()->tickets()->create(['category' => 'other', 'status' => 'open', 'last_message_at' => now()]);

        $this->actingAs($this->staffWithRole('Manager'))->get(route('admin.customers.show', $customer))
            ->assertInertia(fn (Assert $page) => $page
                ->where('line', ['label' => 'Offline 2 hours', 'tone' => 'danger'])
                ->where('billing.note', ['label' => '৳800, 6 days late', 'tone' => 'danger'])
                ->has('tickets', 2)
                ->where('tickets.0.message', 'The red light is on')->where('tickets.0.waited', '1 hour')
                ->where('tickets.1.waited', null));

        $this->actingAs($this->staffWithRole('NOC engineer', $this->pop->region))->get(route('admin.customers.show', $customer))
            ->assertInertia(fn (Assert $page) => $page->where('billing', null)->where('ticketKinds', []));
    }

    public function test_regional_staff_only_see_and_change_their_own_regions_customers()
    {
        $other = Customer::factory()->create(['name' => 'Far Away']);
        $mine = Customer::factory()->create(['name' => 'Near By', 'pop_id' => $this->pop->id]);
        $agent = $this->staffWithRole('Support agent', $this->pop->region);

        $this->actingAs($agent)->get(route('admin.customers.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/customers/Index')
                ->has('customers.data', 1)
                ->where('customers.data.0.name', 'Near By')
                ->where('total', 1)
                ->has('pops', 1));

        $this->actingAs($agent)->get(route('admin.customers.show', $mine))->assertOk();
        $this->actingAs($agent)->get(route('admin.customers.show', $other))->assertForbidden();
        $this->actingAs($agent)->get(route('admin.customers.edit', $other))->assertForbidden();
        $this->actingAs($agent)->put(route('admin.customers.update', $other), $this->form())->assertForbidden();

        // Nor put a new customer on another region's POP.
        $this->actingAs($agent)
            ->post(route('admin.customers.store'), $this->form(['pop_id' => $other->pop_id]))
            ->assertSessionHasErrors('pop_id');
    }

    public function test_resellers_only_see_the_customers_they_sold()
    {
        $reseller = $this->staffWithRole('Reseller', $this->pop->region);
        Customer::factory()->create(['pop_id' => $this->pop->id]);

        $this->actingAs($reseller)
            ->post(route('admin.customers.store'), $this->form())
            ->assertSessionHasNoErrors();

        $sold = Customer::where('pppoe_username', 'rahim.mrp')->sole();
        $this->assertSame($reseller->id, $sold->reseller_id);

        $this->actingAs($reseller)->get(route('admin.customers.index'))
            ->assertInertia(fn (Assert $page) => $page->has('customers.data', 1)->where('customers.data.0.id', $sold->id));
    }

    public function test_view_only_staff_see_customers_but_cannot_change_them()
    {
        $customer = Customer::factory()->create(['pop_id' => $this->pop->id]);
        $technician = $this->staffWithRole('Field technician', $this->pop->region);

        $this->actingAs($technician)->get(route('admin.customers.show', $customer))
            ->assertInertia(fn (Assert $page) => $page->where('canEdit', false));
        $this->actingAs($technician)->get(route('admin.customers.create'))->assertForbidden();
        $this->actingAs($technician)->post(route('admin.customers.store'), $this->form())->assertForbidden();
        $this->actingAs($technician)->put(route('admin.customers.update', $customer), $this->form())->assertForbidden();
    }

    public function test_search_finds_by_mobile_written_any_way_and_by_username()
    {
        Customer::factory()->create(['name' => 'Rahim', 'phone' => '01711000000', 'pppoe_username' => 'rahim.mrp']);
        Customer::factory()->create(['name' => 'Karim', 'phone' => '01819000000', 'pppoe_username' => 'karim.dhn']);
        $manager = $this->staffWithRole('Manager');

        foreach (['01711-000', 'rahim.m', 'Rah'] as $search) {
            $this->actingAs($manager)->get(route('admin.customers.index', ['search' => $search]))
                ->assertInertia(fn (Assert $page) => $page->has('customers.data', 1)->where('customers.data.0.name', 'Rahim'));
        }

        // Words without digits must not match every phone number.
        $this->actingAs($manager)->get(route('admin.customers.index', ['search' => 'nobody']))
            ->assertInertia(fn (Assert $page) => $page->has('customers.data', 0));
    }

    public function test_kyc_images_are_stored_encrypted_and_shown_only_to_allowed_staff()
    {
        $manager = $this->staffWithRole('Manager');

        $this->actingAs($manager)
            ->post(route('admin.customers.store'), $this->form([
                'nid' => '1234 5678 90',
                'nid_front' => UploadedFile::fake()->image('front.jpg', 2400, 1600),
                'nid_back' => UploadedFile::fake()->image('back.png', 800, 500),
            ]))
            ->assertSessionHasNoErrors();

        $customer = Customer::sole();
        $this->assertSame('1234567890', $customer->nid);

        // On disk: ciphertext, not an image; decrypted: a JPEG no larger than 1600 px.
        $stored = (string) Storage::disk('local')->get((string) $customer->nid_front);
        $this->assertStringNotContainsString("\xFF\xD8\xFF", $stored);
        $size = getimagesizefromstring(Crypt::decryptString($stored));
        $this->assertSame([1600, 1067, 'image/jpeg'], [$size[0] ?? null, $size[1] ?? null, $size['mime'] ?? null]);

        $this->actingAs($manager)
            ->get(route('admin.customers.documents.show', [$customer, 'nid_front']))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($manager)->get(route('admin.customers.documents.show', [$customer, 'photo']))->assertNotFound();
        $this->actingAs($this->staffWithRole('Support agent', Region::factory()->create()))
            ->get(route('admin.customers.documents.show', [$customer, 'nid_front']))
            ->assertForbidden();
    }

    public function test_checking_the_nid_needs_both_sides_and_a_new_image_clears_the_check()
    {
        $manager = $this->staffWithRole('Manager');
        $customer = Customer::factory()->create(['pop_id' => $this->pop->id, 'package_id' => $this->package->id, 'nid' => '1234567890']);

        $this->actingAs($manager)->post(route('admin.customers.kyc-verified', $customer));
        $this->assertNull($customer->refresh()->kyc_verified_at);

        $form = $this->form(['pppoe_username' => $customer->pppoe_username]);
        $this->actingAs($manager)->put(route('admin.customers.update', $customer), [
            ...$form,
            'nid_front' => UploadedFile::fake()->image('front.jpg'),
            'nid_back' => UploadedFile::fake()->image('back.jpg'),
        ])->assertSessionHasNoErrors();
        $oldFront = (string) $customer->refresh()->nid_front;

        $this->actingAs($manager)->post(route('admin.customers.kyc-verified', $customer));
        $this->assertNotNull($customer->refresh()->kyc_verified_at);
        $this->assertSame($manager->id, $customer->kyc_verified_by);

        // A replaced card image must be checked again, and the old file is gone.
        $this->actingAs($manager)->put(route('admin.customers.update', $customer), [
            ...$form,
            'nid_front' => UploadedFile::fake()->image('again.jpg'),
        ])->assertSessionHasNoErrors();

        $this->assertNull($customer->refresh()->kyc_verified_at);
        Storage::disk('local')->assertMissing($oldFront);
        Storage::disk('local')->assertExists((string) $customer->nid_front);
    }

    public function test_the_packages_list_counts_customers_in_the_viewers_scope()
    {
        Customer::factory()->count(2)->create(['pop_id' => $this->pop->id, 'package_id' => $this->package->id]);
        Customer::factory()->create(['package_id' => $this->package->id]);

        $this->actingAs($this->staffWithRole('Manager'))->get(route('admin.packages.index'))
            ->assertInertia(fn (Assert $page) => $page->where('packages.0.customers', 3));

        $this->actingAs($this->staffWithRole('Support agent', $this->pop->region))->get(route('admin.packages.index'))
            ->assertInertia(fn (Assert $page) => $page->where('packages.0.customers', 2));
    }
}
