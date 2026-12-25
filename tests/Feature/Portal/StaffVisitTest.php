<?php

namespace Tests\Feature\Portal;

use App\Actions\Billing\IssueInvoice;
use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Package;
use App\Models\Region;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Staff using a customer's portal from the admin console. */
class StaffVisitTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->customer = Customer::factory()->create(['name' => 'Karim Ahmed', 'pppoe_password' => 'router123']);
    }

    public function test_only_staff_who_may_edit_the_customer_and_see_bills_get_in()
    {
        $region = $this->customer->pop->region;
        $elsewhere = Region::factory()->create();

        foreach (['Owner' => true, 'Manager' => true, 'Billing officer' => false, 'NOC engineer' => false] as $role => $allowed) {
            $this->assertSame($allowed, $this->open($this->staffWithRole($role)), $role);
        }

        $this->assertTrue($this->open($this->staffWithRole('Support agent', $region)));
        $this->assertFalse($this->open($this->staffWithRole('Support agent', $elsewhere)));
        $this->assertFalse($this->open($this->staffWithRole('Field technician', $region)));
        $this->assertFalse($this->open($this->staffWithRole('Cash collector', $region)));

        $reseller = $this->staffWithRole('Reseller');
        $this->assertFalse($this->open($reseller));
        $this->customer->forceFill(['reseller_id' => $reseller->id])->save();
        $this->assertTrue($this->open($reseller));
    }

    public function test_the_list_and_the_customers_page_show_the_button_only_to_those_who_get_in()
    {
        foreach (['Manager' => true, 'Billing officer' => false, 'NOC engineer' => false] as $role => $shown) {
            $staff = $this->staffWithRole($role);
            $this->assertSame($shown, $this->open($staff), $role);
            $this->actingAs($staff, 'web');
            $this->get(route('admin.customers.index'))->assertInertia(fn ($page) => $page->has('customers.data', 1)->where('canOpenPortal', $shown));
            $this->get(route('admin.customers.show', $this->customer))->assertInertia(fn ($page) => $page->where('canOpenPortal', $shown));
        }
    }

    public function test_staff_can_do_everything_there_and_it_is_saved_under_their_name()
    {
        Storage::fake('local');
        $staff = $this->staffWithRole('Manager');
        $dearer = Package::factory()->create(['price' => $this->customer->package->price + 50000, 'type' => $this->customer->package->type, 'self_upgrade' => true]);
        $this->assertTrue($this->open($staff));

        foreach (['home', 'bills', 'usage', 'packages', 'support', 'router', 'nid', 'password'] as $page) {
            $this->get(route("portal.{$page}"))->assertOk()->assertInertia(fn ($inertia) => $inertia->where('customer.name', 'Karim Ahmed')->where('customer.visited', true));
        }

        // The router password needs no code from the customer's phone; the rules stay.
        $this->put(route('portal.router.update'), ['password' => 'short'])->assertSessionHasErrors('password');
        $this->put(route('portal.router.update'), ['password' => 'newrouter1'])->assertSessionHasNoErrors();
        $this->assertSame('newrouter1', $this->customer->refresh()->pppoe_password);

        // The account password still does: with it, staff could come back as the customer, unseen.
        $this->put(route('portal.password.update'), ['password' => 'sunnyday1'])->assertSessionHasErrors('code');
        $this->assertNull($this->customer->refresh()->password);

        $this->post(route('portal.packages.upgrade', $dearer))->assertSessionHasNoErrors();
        $this->assertSame($dearer->id, $this->customer->refresh()->package_id);

        $this->post(route('portal.nid.store'), [
            'nid' => '1234567890',
            'nid_front' => UploadedFile::fake()->image('front.jpg'),
            'nid_back' => UploadedFile::fake()->image('back.jpg'),
        ])->assertSessionHasNoErrors();

        $this->post(route('portal.support.store'), ['category' => 'billing', 'body' => 'My bill looks wrong.'])->assertSessionHasNoErrors();
        $ticket = Ticket::query()->sole();
        $this->post(route('portal.support.reply', $ticket), ['body' => 'It is the December bill.'])->assertSessionHasNoErrors();
        $this->assertSame([$staff->id, $staff->id], $ticket->messages()->pluck('written_by')->all());
        $this->assertSame([null, null], $ticket->messages()->pluck('user_id')->all());

        foreach ([AuditAction::PortalOpened, AuditAction::RouterLoginChanged, AuditAction::PackageUpgraded, AuditAction::NidSent] as $action) {
            $this->assertSame($staff->id, AuditLog::query()->where('action', $action)->sole()->user_id, $action->value);
        }

        $this->assertSame('staff, in the customer portal', AuditLog::query()->where('action', AuditAction::PackageUpgraded)->sole()->after['by'] ?? null);
    }

    public function test_leaving_goes_back_to_the_customer_and_keeps_staff_signed_in()
    {
        $staff = $this->staffWithRole('Manager');
        $this->open($staff);

        $this->post(route('portal.logout'))->assertRedirect(route('admin.customers.show', $this->customer));
        $this->assertGuest('customer');
        $this->assertAuthenticatedAs($staff, 'web');
        $this->get(route('portal.home'))->assertRedirect(route('portal.login'));
    }

    public function test_a_visit_ends_after_half_an_hour_or_when_the_right_is_taken_away()
    {
        $staff = $this->staffWithRole('Manager');
        $this->open($staff);
        $this->travel(29)->minutes();
        $this->get(route('portal.home'))->assertOk();
        $this->travel(2)->minutes();
        $this->put(route('portal.router.update'), ['password' => 'newrouter1'])->assertRedirect(route('admin.customers.show', $this->customer));
        $this->assertGuest('customer');
        $this->assertSame('router123', $this->customer->refresh()->pppoe_password);

        $this->assertTrue($this->open($staff));
        $staff->role->forceFill(['permissions' => ['customers' => 'view']])->save();
        $this->get(route('portal.bills'))->assertRedirect(route('admin.customers.show', $this->customer));
        $this->assertGuest('customer');

        // Signed out as staff, but the customer's sign-in is somehow still there.
        $staff->role->forceFill(['permissions' => ['customers' => 'manage', 'billing' => 'view']])->save();
        $this->assertTrue($this->open($staff));
        auth('web')->logout();
        $this->get(route('portal.home'))->assertRedirect(route('dashboard'));
        $this->assertGuest('customer');
    }

    public function test_leaving_starts_a_new_session_so_a_late_request_cannot_bring_the_old_one_back()
    {
        $session = function (): string {
            $this->withCookie(config('session.cookie'), session()->getId());

            return session()->getId();
        };
        $staff = $this->staffWithRole('Manager');

        $this->open($staff);
        $before = $session();
        $this->get(route('portal.usage'))->assertOk();
        $this->assertSame($before, session()->getId());
        $this->post(route('portal.logout'));
        $this->assertNotSame($before, session()->getId());

        // The same when the visit runs out.
        $this->open($staff);
        $before = $session();
        $this->travel(31)->minutes();
        $this->get(route('portal.usage'))->assertRedirect(route('admin.customers.show', $this->customer));
        $this->assertNotSame($before, session()->getId());
    }

    public function test_a_new_customer_password_does_not_sign_visiting_staff_out()
    {
        $this->customer->forceFill(['password' => 'sunnyday1'])->save();
        // Signed in through the session, as in a browser; each request reads the customer again.
        auth('web')->login($this->staffWithRole('Manager'));
        $this->post(route('admin.customers.portal', $this->customer))->assertRedirect(route('portal.home'));
        $visit = function () {
            auth()->forgetGuards();

            return $this->get(route('portal.home'));
        };
        $visit()->assertOk();

        $this->customer->forceFill(['password' => 'rainyday2'])->save();
        $visit()->assertOk();

        auth()->forgetGuards();
        auth()->shouldUse('web');
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_paying_from_a_visit_names_the_staff_member()
    {
        $staff = $this->staffWithRole('Manager');
        $invoice = app(IssueInvoice::class)->handle($this->customer);
        $lines = fn () => AuditLog::query()->where('action', 'payment.started')->get();

        $this->actingAs($this->customer, 'customer')->get(route('portal.bills.pay', $invoice))->assertRedirect();
        $this->assertCount(0, $lines());

        $this->open($staff);
        $this->get(route('portal.bills.pay', $invoice))->assertRedirect();
        $this->assertSame($staff->id, $lines()->sole()->user_id);
        $this->assertSame($invoice->number, $lines()->sole()->after['invoice'] ?? null);
    }

    public function test_a_customer_on_a_browser_with_staff_signed_in_is_still_the_customer()
    {
        $this->actingAs($this->staffWithRole('Manager'), 'web');
        $this->actingAs($this->customer, 'customer');

        $this->get(route('portal.home'))->assertInertia(fn ($page) => $page->where('customer.visited', false));
        $this->put(route('portal.router.update'), ['password' => 'newrouter1'])->assertSessionHasErrors('code');
        $this->post(route('portal.support.store'), ['category' => 'billing', 'body' => 'Hello'])->assertSessionHasNoErrors();
        $this->assertNull(Ticket::query()->sole()->messages()->sole()->written_by);
        $this->post(route('portal.logout'))->assertRedirect(route('portal.login'));
    }

    /** Whether the staff member gets into the portal. */
    private function open(User $staff): bool
    {
        auth('customer')->logout();
        $response = $this->actingAs($staff, 'web')->post(route('admin.customers.portal', $this->customer));

        if ($response->isForbidden()) {
            $this->assertGuest('customer');

            return false;
        }

        $response->assertRedirect(route('portal.home'));
        $this->assertAuthenticatedAs($this->customer, 'customer');

        return true;
    }
}
