<?php

namespace Tests\Feature\Customers;

use App\Enums\CustomerStatus;
use App\Enums\FieldJobStatus;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Customer;
use App\Models\FieldJob;
use App\Models\Region;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FieldJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_technician_takes_and_finishes_a_new_connection_which_turns_the_customer_on()
    {
        $this->travelTo('2026-12-24 06:00:00'); // the same day in UTC and in Dhaka
        $customer = Customer::factory()->create(['status' => CustomerStatus::Pending]);
        $agent = $this->staffWithRole('Support agent', $customer->region);
        $technician = $this->staffWithRole('Field technician', $customer->region);
        $colleague = $this->staffWithRole('Field technician', $customer->region);
        $elsewhere = $this->staffWithRole('Field technician', Region::factory()->create());

        $this->actingAs($technician)->post(route('admin.jobs.store', $customer), ['type' => 'installation'])->assertForbidden();
        $this->actingAs($agent)->post(route('admin.jobs.store', $customer), ['type' => 'installation', 'assigned_to' => $elsewhere->id])->assertSessionHasErrors('assigned_to');
        $this->post(route('admin.jobs.store', $customer), ['type' => 'installation', 'due_on' => now()->toDateString(), 'note' => 'Third floor'])->assertSessionHasNoErrors();
        $job = FieldJob::query()->sole();

        $this->actingAs($elsewhere)->get(route('admin.jobs.show', $job))->assertForbidden();
        $this->actingAs($technician)->post(route('admin.jobs.take', $job))->assertSessionHasNoErrors();
        $this->actingAs($colleague)->post(route('admin.jobs.take', $job))->assertRedirect(route('admin.jobs', ['status' => 'open']));
        $this->assertSame($technician->id, $job->refresh()->assigned_to);
        $this->post(route('admin.jobs.finish', $job), ['result' => 'Mine'])->assertForbidden();

        $this->actingAs($technician)->get(route('admin.jobs.show', $job))->assertInertia(fn ($page) => $page->where('turnsOn', true)->where('canPlan', false)->where('canTake', false)->where('job.kind', 'installation')->where('job.day.title', 'Today')->where('job.days_late', 0));
        $this->post(route('admin.jobs.finish', $job), ['result' => 'Fiber and router in', 'latitude' => '23.8042', 'longitude' => '90.3667'])->assertSessionHasNoErrors();

        $customer->refresh();
        $this->assertSame([CustomerStatus::Active, 23.8042, 90.3667], [$customer->status, $customer->latitude, $customer->longitude]);
        $this->assertDatabaseHas('radcheck', ['customer_id' => $customer->id]);
        $this->assertSame(FieldJobStatus::Done, $job->refresh()->status);
        $this->post(route('admin.jobs.finish', $job), ['result' => 'Again'])->assertSessionHasErrors('result');
    }

    public function test_a_repair_leaves_the_status_alone_and_a_closed_job_cannot_be_changed()
    {
        $customer = Customer::factory()->create(['status' => CustomerStatus::Suspended]);
        $manager = $this->staffWithRole('Manager');
        $this->actingAs($manager)->post(route('admin.jobs.store', $customer), ['type' => 'repair', 'assigned_to' => $manager->id]);
        $job = FieldJob::query()->sole();

        $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('attention', fn ($items) => collect($items)->contains('title', '1 technician job for you')));
        $this->post(route('admin.jobs.finish', $job), ['result' => 'New cable'])->assertSessionHasNoErrors();
        $this->assertSame(CustomerStatus::Suspended, $customer->refresh()->status);
        $this->post(route('admin.jobs.cancel', $job))->assertStatus(422);
        $this->put(route('admin.jobs.update', $job), ['note' => 'x'])->assertStatus(422);
    }

    public function test_the_list_goes_by_day_in_the_company_time_zone_and_the_buttons_narrow_it()
    {
        // 25 December in Dhaka, still 24 December in UTC.
        $this->travelTo('2026-12-24 20:00:00');
        $manager = $this->staffWithRole('Manager');
        $job = fn (?string $due, ?int $to = null, string $status = 'open') => FieldJob::query()->create([
            'customer_id' => Customer::factory()->create()->id, 'type' => 'repair', 'status' => $status,
            'assigned_to' => $to, 'created_by' => $manager->id, 'due_on' => $due, 'finished_at' => $status === 'open' ? null : now(),
        ])->id;
        $any = $job(null);
        $tomorrow = $job('2026-12-26', $manager->id);
        $today = $job('2026-12-25', $manager->id);
        $late = $job('2026-12-23');
        $done = $job('2026-12-20', $manager->id, 'done');

        $sees = fn (array $query, array $ids) => $this->actingAs($manager)->get(route('admin.jobs', $query))
            ->assertInertia(fn ($page) => $page->where('jobs.data', fn ($jobs) => $jobs->pluck('id')->all() === $ids)->missing('technicians'));

        $sees([], [$late, $today, $tomorrow, $any])->assertInertia(fn ($page) => $page
            ->where('jobs.data', fn ($jobs) => $jobs->pluck('day.title')->all() === ['Late', 'Today', 'Tomorrow', 'Any day'])
            ->where('jobs.data.0.days_late', 2)
            ->where('counts', ['open' => 4, 'late' => 1, 'free' => 2]));
        $sees(['status' => 'late'], [$late]);
        $sees(['status' => 'free'], [$late, $any]);
        $sees(['status' => 'done'], [$done]);
    }

    public function test_only_staff_who_plan_jobs_get_the_technicians_and_how_busy_they_are()
    {
        $customer = Customer::factory()->create();
        $agent = $this->staffWithRole('Support agent', $customer->region);
        $technician = $this->staffWithRole('Field technician', $customer->region);
        $plan = fn (?string $due, ?int $to) => FieldJob::query()->create(['customer_id' => $customer->id, 'type' => 'repair', 'status' => 'open', 'assigned_to' => $to, 'created_by' => $agent->id, 'due_on' => $due]);
        $plan('2027-01-05', $technician->id);
        $plan('2027-01-05', $technician->id);
        $plan(null, $technician->id);
        $free = $plan(null, null);
        $ask = fn () => $this->get(route('admin.jobs', ['job' => $free->id]), [
            'X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Component' => 'admin/jobs/Index', 'X-Inertia-Partial-Data' => 'technicians',
        ]);

        $this->actingAs($agent);
        $people = collect($ask()->assertOk()->json('props.technicians'));
        $this->assertEquals(['2027-01-05' => 2, '' => 1], $people->firstWhere('value', (string) $technician->id)['busy']);

        $this->actingAs($technician);
        $ask()->assertForbidden();
        $this->actingAs($this->staffWithRole('Support agent', Region::factory()->create()));
        $ask()->assertNotFound();
    }
}
