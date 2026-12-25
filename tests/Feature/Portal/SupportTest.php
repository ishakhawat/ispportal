<?php

namespace Tests\Feature\Portal;

use App\Enums\AccessLevel;
use App\Enums\Area;
use App\Enums\ConnectionType;
use App\Enums\CustomerStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentGateway;
use App\Enums\Scope;
use App\Enums\SettingGroup;
use App\Enums\SmsEvent;
use App\Enums\TicketStatus;
use App\Jobs\DeliverSms;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\IpBlock;
use App\Models\Outage;
use App\Models\Role;
use App\Models\Setting;
use App\Models\StaticIp;
use App\Models\Ticket;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SupportTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->customer = Customer::factory()->create(['name' => 'Rahim Uddin']);
    }

    public function test_a_ticket_goes_from_question_to_answer_to_closed_and_open_again()
    {
        $staff = $this->staff();
        $this->actingAs($this->customer, 'customer')->post(route('portal.support.store'), ['category' => 'no_internet', 'body' => 'The red light is on.'])->assertSessionHasNoErrors();
        $ticket = Ticket::query()->sole();
        $this->assertSame(TicketStatus::Open, $ticket->status);
        Queue::assertNotPushed(DeliverSms::class);

        $this->actingAs($staff, 'web')->get(route('admin.tickets', ['status' => 'open']))->assertInertia(fn ($page) => $page->has('tickets.data', 1)->where('waiting', 1));
        $this->post(route('admin.tickets.reply', $ticket), ['body' => 'A technician is coming.'])->assertSessionHasNoErrors();
        $this->assertSame(TicketStatus::Answered, $ticket->refresh()->status);
        Queue::assertPushed(DeliverSms::class, 1);

        // The customer reads the answer as from the company, never from a named person.
        $this->actingAs($this->customer, 'customer')->get(route('portal.support.show', $ticket))
            ->assertInertia(fn ($page) => $page->has('messages', 2)->where('messages.0.mine', true)->where('messages.0.day', 'Today')->where('messages.0.person', 'Rahim Uddin')->where('messages.1.person', config('app.name'))->where('messages.1.author', config('app.name'))->missing('messages.1.user'));

        // "Send and close" answers and closes at once.
        $this->actingAs($staff, 'web')->post(route('admin.tickets.reply', $ticket), ['body' => 'It is fixed.', 'close' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(TicketStatus::Closed, $ticket->refresh()->status);
        Queue::assertPushed(DeliverSms::class, 2);

        $ticket->update(['status' => TicketStatus::Open]);
        $this->post(route('admin.tickets.close', $ticket));
        $this->assertSame(TicketStatus::Closed, $ticket->refresh()->status);

        $this->actingAs($this->customer, 'customer')->post(route('portal.support.reply', $ticket), ['body' => 'It is down again.']);
        $this->assertSame(TicketStatus::Open, $ticket->refresh()->status);
        $this->assertNull($ticket->messages()->latest('id')->first()->user_id);
        Queue::assertPushed(DeliverSms::class, 2);
    }

    public function test_customers_and_staff_reach_only_the_tickets_and_bills_they_may_see()
    {
        $other = Customer::factory()->create();
        $ticket = $other->tickets()->create(['category' => 'billing', 'status' => 'open', 'last_message_at' => now()]);
        $bill = $this->bill($other);

        $this->actingAs($this->customer, 'customer');
        $this->get(route('portal.support.show', $ticket))->assertNotFound();
        $this->post(route('portal.support.reply', $ticket), ['body' => 'Hi'])->assertNotFound();
        $this->get(route('portal.bills.show', $bill))->assertNotFound();

        // View only: may read, not answer or close.
        $viewer = $this->staff(AccessLevel::View);
        $this->actingAs($viewer, 'web')->get(route('admin.tickets', ['ticket' => $ticket->id]))->assertInertia(fn ($page) => $page->where('ticket.id', $ticket->id)->where('canAnswer', false));
        $this->post(route('admin.tickets.reply', $ticket), ['body' => 'Hi'])->assertForbidden();
        $this->post(route('admin.tickets.close', $ticket))->assertForbidden();

        // A reseller sees their own customers' tickets only.
        $reseller = $this->staff(scope: Scope::Own);
        $this->actingAs($reseller, 'web')->get(route('admin.tickets'))->assertInertia(fn ($page) => $page->has('tickets.data', 0)->where('waiting', 0));
        $this->get(route('admin.tickets', ['ticket' => $ticket->id]))->assertNotFound();
        $this->post(route('admin.tickets.reply', $ticket), ['body' => 'Hi'])->assertForbidden();

        $this->actingAs($this->staff(AccessLevel::None), 'web')->get(route('admin.tickets'))->assertForbidden();
        $this->assertSame(0, $ticket->messages()->count());
    }

    public function test_staff_write_down_a_request_and_it_waits_as_the_customers_own_words()
    {
        $staff = $this->staff();
        $this->actingAs($staff, 'web');
        $send = fn (array $values = []) => $this->post(route('admin.tickets.store'), [...['customer_id' => $this->customer->id, 'category' => 'static_ip', 'body' => 'Called about cameras.'], ...$values]);

        $send(['customer_id' => '', 'category' => '', 'body' => ''])->assertSessionHasErrors(['customer_id' => 'Choose the customer.', 'category', 'body']);
        $send(['customer_id' => 9999])->assertSessionHasErrors('customer_id');
        $sent = $send()->assertSessionHasNoErrors();
        $ticket = Ticket::query()->sole();
        $sent->assertRedirect(route('admin.tickets', ['ticket' => $ticket->id]));
        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertNull($ticket->messages()->sole()->user_id);
        $this->assertSame($staff->id, $ticket->messages()->sole()->written_by);
        Queue::assertNotPushed(DeliverSms::class);
        $this->get(route('admin.tickets', ['ticket' => $ticket->id]))
            ->assertInertia(fn ($page) => $page->where('ticket.messages.0.mine', false)->where('ticket.customer.line.label', 'Offline now')->where('ticket.messages.0.author', "Rahim Uddin, written down by {$staff->name}"));

        // The same limits as in My account, in words for staff.
        $send()->assertSessionHasErrors(['category' => 'This customer already asked for a static IP. Answer that ticket.']);

        $this->actingAs($this->customer, 'customer')->get(route('portal.support.show', $ticket))
            ->assertInertia(fn ($page) => $page->where('messages.0.mine', true)->where('messages.0.author', 'You, written down by '.config('app.name')));
    }

    public function test_staff_find_and_write_for_their_own_customers_only()
    {
        $mine = Customer::factory()->create(['name' => 'Rahim Mia']);
        $reseller = $this->staff(scope: Scope::Own);
        $mine->forceFill(['reseller_id' => $reseller->id])->save();
        $mine->tickets()->create(['category' => 'billing', 'status' => 'open', 'last_message_at' => now()->subHours(3)]);
        $mine->tickets()->create(['category' => 'other', 'status' => 'closed', 'last_message_at' => now()]);
        $found = fn (User $staff, string $text, Closure $check) => $this->actingAs($staff, 'web')->get(route('admin.tickets', ['find' => $text]))
            ->assertInertia(fn ($page) => $page->missing('customers')->reloadOnly('customers', $check));

        $found($reseller, 'Rahim', fn ($page) => $page->has('customers', 1)->where('customers.0.id', $mine->id)
            ->has('customers.0.waiting', 1)->where('customers.0.waiting.0.waited', '3 hours'));
        $found($reseller, ' ', fn ($page) => $page->has('customers', 0));
        $found($this->staff(AccessLevel::View), 'Rahim', fn ($page) => $page->has('customers', 0));

        $values = ['customer_id' => $this->customer->id, 'category' => 'other', 'body' => 'Hi'];
        $this->actingAs($reseller, 'web')->post(route('admin.tickets.store'), $values)->assertForbidden();
        $this->actingAs($this->staff(AccessLevel::View), 'web')->post(route('admin.tickets.store'), $values)->assertForbidden();
        $this->assertSame(0, $this->customer->tickets()->count());
    }

    public function test_the_list_puts_no_internet_first_and_says_how_each_line_is()
    {
        $down = Customer::factory()->create();
        $down->pop->update(['name' => 'Uttara POP']);
        Outage::query()->create(['pop_id' => $down->pop_id, 'online_before' => 3, 'dropped' => 3, 'started_at' => now()->subHour()]);
        $unpaid = Customer::factory()->create();
        $unpaid->forceFill(['status' => CustomerStatus::Suspended, 'suspended_unpaid' => true])->save();
        $online = Customer::factory()->create();
        DB::table('radacct')->insert(['acctuniqueid' => 'on', 'username' => $online->pppoe_username, 'acctstarttime' => now()->subDay(), 'acctupdatetime' => now()]);
        $static = Customer::factory()->create(['connection_type' => ConnectionType::Static]);

        foreach ([[$unpaid, 'billing', 30], [$online, 'slow_internet', 20], [$static, 'other', 10], [$this->customer, 'no_internet', 2], [$down, 'no_internet', 5]] as [$customer, $kind, $hours]) {
            $customer->tickets()->create(['category' => $kind, 'status' => 'open', 'last_message_at' => now()->subHours($hours)])->messages()->create(['body' => "Asks about {$kind}"]);
        }

        $this->actingAs($this->staff(), 'web')->get(route('admin.tickets'))->assertInertia(fn ($page) => $page
            ->where('ticket', null)->where('waiting', 5)->where('oldest', '1 day')->where('filters.status', 'open')
            ->where('tickets.data', fn ($rows) => $rows->pluck('line.label')->all() === ['Uttara POP is down', 'Offline now', 'Suspended, bill unpaid', 'Online', 'Not known']
                && $rows->pluck('late')->all() === [false, false, true, false, false])
            ->where('tickets.data.0.message', 'Asks about no_internet'));

        $this->get(route('admin.tickets', ['kind' => 'billing']))->assertInertia(fn ($page) => $page->has('tickets.data', 1)->where('waiting', 5));

        // Answered: who answered, and nothing about the line.
        $staff = $this->staff();
        $this->actingAs($staff, 'web')->post(route('admin.tickets.reply', $online->tickets()->sole()), ['body' => 'Try now.']);
        $this->get(route('admin.tickets', ['status' => 'answered']))->assertInertia(fn ($page) => $page->has('tickets.data', 1)
            ->where('tickets.data.0.message', 'Try now.')->where('tickets.data.0.answered_by', $staff->name)->where('tickets.data.0.line', null));
        $this->get(route('admin.tickets', ['status' => 'all']))->assertInertia(fn ($page) => $page->has('tickets.data', 5));

        // The next page opens without the ticket that is in the window now.
        foreach (range(1, 21) as $n) {
            $static->tickets()->create(['category' => 'other', 'status' => 'open', 'last_message_at' => now()]);
        }
        $this->get(route('admin.tickets', ['status' => 'all', 'ticket' => $static->tickets()->first()->id]))
            ->assertInertia(fn ($page) => $page->where('tickets.next_page_url', route('admin.tickets', ['status' => 'all', 'page' => 2])));
    }

    public function test_static_ip_is_asked_for_once_and_not_by_someone_who_has_one()
    {
        $this->actingAs($this->customer, 'customer');
        $ask = fn () => $this->post(route('portal.support.store'), ['category' => 'static_ip', 'body' => 'For my cameras.']);
        $ask()->assertSessionHasNoErrors();
        $ask()->assertSessionHasErrors('category');

        Ticket::query()->update(['status' => TicketStatus::Closed]);
        StaticIp::query()->create(['ip' => '203.0.113.10', 'ip_block_id' => IpBlock::factory()->create()->id, 'customer_id' => $this->customer->id, 'price' => 50000, 'assigned_at' => now()]);
        $ask()->assertSessionHasErrors('category');
        $this->get(route('portal.support'))->assertInertia(fn ($page) => $page->has('categories', 4));
        $this->assertSame(1, Ticket::query()->count());
    }

    public function test_a_customer_cannot_open_endless_tickets_or_send_an_empty_one()
    {
        $this->actingAs($this->customer, 'customer');
        $ask = fn (string $body) => $this->post(route('portal.support.store'), ['category' => 'other', 'body' => $body]);

        $ask('')->assertSessionHasErrors('body');
        $ask(str_repeat('x', 2001))->assertSessionHasErrors('body');
        foreach (range(1, 5) as $n) {
            $ask("Question {$n}")->assertSessionHasNoErrors();
        }
        $ask('One more')->assertSessionHasErrors('body');
        $this->assertSame(5, Ticket::query()->count());
    }

    public function test_an_sms_added_after_the_settings_were_saved_is_still_sent()
    {
        $events = SmsEvent::defaults();
        unset($events[SmsEvent::TicketAnswered->value]);
        Setting::query()->create(['group' => SettingGroup::Sms, 'values' => ['events' => $events]]);
        $ticket = $this->customer->tickets()->create(['category' => 'other', 'status' => 'open', 'last_message_at' => now()]);

        $this->actingAs($this->staff(), 'web')->post(route('admin.tickets.reply', $ticket), ['body' => 'Done.']);

        Queue::assertPushed(DeliverSms::class, 1);
    }

    public function test_the_receipt_shows_how_it_was_paid_and_names_the_collector_to_staff_only()
    {
        $collector = $this->staff();
        $bill = $this->bill($this->customer, vat: 15000);
        $bill->payments()->create(['customer_id' => $this->customer->id, 'method' => PaymentGateway::Cash, 'amount' => 115000, 'reference' => 'R-77', 'received_by' => $collector->id, 'paid_at' => now()]);

        $this->actingAs($this->customer, 'customer')->get(route('portal.bills.show', $bill))
            ->assertInertia(fn ($page) => $page->component('portal/Bill')->where('bill.total', '৳1,150.00')->where('bill.vat_included', false)->where('bill.payments.0.reference', 'R-77')->missing('bill.payments.0.by'))
            ->assertDontSee($collector->name);
        $this->actingAs($collector, 'web')->get(route('admin.invoices.show', $bill))
            ->assertInertia(fn ($page) => $page->where('bill.payments.0.by', $collector->name));
    }

    private function bill(Customer $customer, int $vat = 0): Invoice
    {
        return $customer->invoices()->create([
            'number' => 'INV-'.$customer->id, 'period_start' => '2027-01-01', 'period_end' => '2027-02-01', 'due_at' => '2027-01-01',
            'status' => InvoiceStatus::Paid, 'currency' => 'BDT', 'subtotal' => 100000, 'vat' => $vat, 'total' => 100000 + $vat, 'paid_at' => now(),
        ]);
    }

    private function staff(AccessLevel $customers = AccessLevel::Manage, Scope $scope = Scope::All): User
    {
        $role = Role::factory()->with([Area::Customers->value => $customers->value, Area::Billing->value => AccessLevel::View->value], $scope)->create();

        return User::factory()->staff($role)->create();
    }
}
