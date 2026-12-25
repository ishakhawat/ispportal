<?php

namespace Tests\Feature\Admin;

use App\Enums\CustomerStatus;
use App\Enums\RouterStatus;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Pop;
use App\Models\Router;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HeaderTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_bell_shows_each_person_only_what_they_may_see(): void
    {
        [$here, $away] = Pop::factory()->count(2)->create();
        Router::factory()->for($away)->create(['name' => 'Far router'])->forceFill(['status' => RouterStatus::Unreachable, 'checked_at' => now()])->save();

        $this->actingAs($this->staffWithRole('Owner'))->getJson(route('admin.header.attention'))
            ->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.kind', 'router')->assertJsonPath('0.tone', 'danger')->assertJsonPath('0.url', route('admin.network'));
        $this->actingAs($this->staffWithRole('Support agent', $here->region))->getJson(route('admin.header.attention'))->assertOk()->assertJsonCount(0);
    }

    public function test_a_line_keeps_its_key_and_its_mark_rises_only_with_something_newer(): void
    {
        $customer = Customer::factory()->create();
        $ticket = fn (int $minutesAgo) => Ticket::create([
            'customer_id' => $customer->id, 'category' => TicketCategory::Other, 'status' => TicketStatus::Open, 'last_message_at' => now()->subMinutes($minutesAgo),
        ]);
        $this->actingAs($this->staffWithRole('Owner'));
        $line = function (): array {
            $line = collect($this->getJson(route('admin.header.attention'))->assertOk()->json())->firstWhere('kind', 'ticket');
            $this->assertSame('tickets', $line['key']);

            return $line;
        };

        $first = $ticket(30);
        $before = $line();
        $second = $ticket(5);
        $after = $line();
        $this->assertGreaterThan($before['mark'], $after['mark']);

        // Answering the older one changes the number in the line, not what is newest.
        $first->update(['status' => TicketStatus::Answered]);
        $this->assertSame($after['mark'], $line()['mark']);
        $this->assertSame('1 ticket waiting for a reply', $line()['title']);

        // The newest is answered and an older one is left: not new.
        $first->update(['status' => TicketStatus::Open]);
        $second->update(['status' => TicketStatus::Answered]);
        $this->assertLessThan($after['mark'], $line()['mark']);
    }

    public function test_the_search_finds_customers_and_tickets_in_the_staff_members_scope_only(): void
    {
        [$here, $away] = Pop::factory()->count(2)->create();
        $mine = Customer::factory()->for($here)->create(['region_id' => $here->region_id, 'name' => 'Rahim Mia', 'status' => CustomerStatus::Active]);
        $other = Customer::factory()->for($away)->create(['region_id' => $away->region_id, 'name' => 'Rahim Uddin']);
        $ticket = fn (Customer $customer, TicketStatus $status) => Ticket::create([
            'customer_id' => $customer->id, 'category' => TicketCategory::NoInternet, 'status' => $status, 'last_message_at' => now(),
        ]);
        $open = $ticket($mine, TicketStatus::Open);
        $closed = $ticket($mine, TicketStatus::Closed);
        $theirs = $ticket($other, TicketStatus::Open);
        $find = fn (string $text) => $this->getJson(route('admin.header.search', ['search' => $text]));

        $this->actingAs($this->staffWithRole('Support agent', $here->region));
        $row = fn (Ticket $ticket, string $label, string $tone) => [
            'id' => $ticket->id, 'category' => 'No internet', 'customer' => 'Rahim Mia', 'status' => ['label' => $label, 'tone' => $tone],
        ];
        $find('rahim')->assertOk()->assertExactJson([
            'customers' => [[
                'id' => $mine->id, 'code' => $mine->code, 'name' => 'Rahim Mia', 'phone' => $mine->phone,
                'line' => ['label' => 'Offline now', 'tone' => 'danger'],
            ]],
            // Who waits for an answer comes first.
            'tickets' => [$row($open, 'Waiting for reply', 'warning'), $row($closed, 'Closed', 'neutral')],
        ]);
        $find('r')->assertJsonValidationErrors('search');

        // By its number, but never another area's.
        $find("#{$closed->id}")->assertJsonPath('tickets.0.id', $closed->id)->assertJsonCount(1, 'tickets');
        $find("#{$theirs->id}")->assertOk()->assertJsonCount(0, 'tickets');

        // No role: no access to customers.
        $this->actingAs(User::factory()->create());
        $find('rahim')->assertForbidden();
    }

    public function test_the_header_needs_a_signed_in_member_of_staff_with_two_factor(): void
    {
        $this->getJson(route('admin.header.attention'))->assertUnauthorized();

        config(['auth.staff_two_factor' => true]);
        $staff = User::factory()->owner()->create(['two_factor_secret' => null, 'two_factor_confirmed_at' => null]);
        // It asks in the background: refused without a message, which would come back every minute.
        $this->actingAs($staff)->getJson(route('admin.header.attention'))->assertForbidden();
        $this->assertFalse(session()->has('inertia.flash_data'));
        $this->get(route('dashboard'))->assertRedirect(route('security.edit'));
        $this->assertTrue(session()->has('inertia.flash_data'));
    }
}
