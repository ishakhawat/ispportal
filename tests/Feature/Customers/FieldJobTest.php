<?php

namespace Tests\Feature\Customers;

use App\Enums\CustomerStatus;
use App\Enums\FieldJobStatus;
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

        $this->actingAs($technician)->get(route('admin.jobs.show', $job))->assertInertia(fn ($page) => $page->where('turnsOn', true)->where('canPlan', false));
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
}
