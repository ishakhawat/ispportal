<?php

namespace Tests\Feature\Portal;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NidTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_customer_sends_their_nid_until_staff_have_checked_it()
    {
        Storage::fake('local');
        $customer = Customer::factory()->create();
        $picture = fn (string $name) => UploadedFile::fake()->image("{$name}.jpg", 640, 400);
        $this->actingAs($customer, 'customer');

        $this->post(route('portal.nid.store'), ['nid' => '123', 'nid_front' => UploadedFile::fake()->create('nid.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors(['nid', 'nid_front', 'nid_back']);
        $this->post(route('portal.nid.store'), ['nid' => '1234 567 890', 'nid_front' => $picture('front'), 'nid_back' => $picture('back')])->assertSessionHasNoErrors();

        $customer->refresh();
        $this->assertSame('1234567890', $customer->nid);
        $front = $customer->nid_front;
        $this->assertStringNotContainsString('JFIF', (string) Storage::disk('local')->get($front));

        // One picture again: the number stays and the old file goes.
        $this->post(route('portal.nid.store'), ['nid_front' => $picture('clearer')])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($front);
        $this->assertSame('1234567890', $customer->refresh()->nid);
        $this->get(route('portal.nid'))->assertInertia(fn ($page) => $page->where('state', 'waiting')->where('documents.0.url', null))->assertDontSee('1234567890');

        $staff = $this->staffWithRole('Manager');
        $this->actingAs($staff, 'web')->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('attention', fn ($items) => collect($items)->contains('title', '1 NID to check')));

        $customer->forceFill(['kyc_verified_at' => now()])->save();
        $this->actingAs($customer->refresh(), 'customer')->post(route('portal.nid.store'), ['nid' => '0987654321'])->assertSessionHasErrors('nid');
        $this->assertSame('1234567890', $customer->refresh()->nid);
        $this->assertCount(2, Storage::disk('local')->allFiles('kyc'));
    }
}
