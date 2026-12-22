<?php

namespace Tests\Feature\Portal;

use App\Enums\AuditAction;
use App\Jobs\DeliverSms;
use App\Models\AuditLog;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class AccountPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '01711000000';

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->customer = Customer::factory()->create(['phone' => self::PHONE, 'pppoe_password' => 'router123']);
    }

    public function test_a_password_is_set_with_an_sms_code_for_every_connection_on_the_number()
    {
        $second = Customer::factory()->create(['phone' => '+8801711000000']);
        $stranger = Customer::factory()->create(['phone' => '01811000000']);
        $this->actingAs($this->customer, 'customer');

        // Checked before any SMS goes out; the router password is refused.
        $this->post(route('portal.password.code'), ['password' => 'onlyletters'])->assertSessionHasErrors('password');
        $this->post(route('portal.password.code'), ['password' => 'router123'])->assertSessionHasErrors('password');
        Queue::assertNothingPushed();

        $this->post(route('portal.password.code'), ['password' => 'sunny day1'])->assertSessionHasErrors('password');
        $this->post(route('portal.password.code'), ['password' => 'sunnyday1'])->assertRedirect(route('portal.password'));
        $code = $this->sentCode();

        $this->put(route('portal.password.update'), ['password' => 'sunnyday1'])->assertSessionHasErrors('code');
        $this->put(route('portal.password.update'), ['password' => 'sunnyday1', 'code' => $code === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
        $this->assertNull($this->customer->refresh()->password);

        $this->put(route('portal.password.update'), ['password' => 'sunnyday1', 'code' => $code])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('sunnyday1', (string) $this->customer->refresh()->password));
        $this->assertTrue(Hash::check('sunnyday1', (string) $second->refresh()->password));
        $this->assertNull($stranger->refresh()->password);
        // The router login did not change, and the log never holds the password.
        $this->assertSame('router123', $this->customer->pppoe_password);
        $this->assertStringNotContainsString('sunnyday1', AuditLog::query()->where('action', AuditAction::AccountPasswordChanged)->sole()->toJson());
    }

    public function test_a_customer_signs_in_with_their_number_and_password()
    {
        // The password page is the main one, with the code page beside it.
        $this->get('/portal/login')->assertInertia(fn ($page) => $page->component('portal/auth/Login'));
        $this->get('/portal/login/get-code')->assertInertia(fn ($page) => $page->component('portal/auth/AskCode'));

        $this->signIn('sunnyday1')->assertSessionHasErrors('password');
        $this->customer->forceFill(['password' => 'sunnyday1'])->save();

        // The router password does not open the account.
        $this->signIn('router123')->assertSessionHasErrors('password');
        $this->assertGuest('customer');

        $this->signIn('sunnyday1', '+880 1711-000000')->assertRedirect(route('portal.home'));
        $this->assertAuthenticatedAs($this->customer, 'customer');
        $this->assertGuest('web');
        $this->get(route('portal.password'))->assertInertia(fn ($page) => $page->where('hasPassword', true));
    }

    public function test_only_connections_with_that_password_can_be_chosen()
    {
        $this->customer->forceFill(['password' => 'sunnyday1'])->save();
        Customer::factory()->create(['phone' => self::PHONE]);
        $same = Customer::factory()->create(['phone' => self::PHONE]);
        $same->forceFill(['password' => 'sunnyday1'])->save();

        $this->signIn('sunnyday1')->assertRedirect(route('portal.choose'));
        $this->get(route('portal.choose'))->assertInertia(fn ($page) => $page->has('accounts', 2));
        $this->assertGuest('customer');
    }

    public function test_passwords_cannot_be_guessed_and_an_unknown_number_looks_the_same()
    {
        $this->customer->forceFill(['password' => 'sunnyday1'])->save();
        $same = ['password' => 'The mobile number, email or password is wrong. No password yet? Sign in with a code.'];
        $this->signIn('wrong1234')->assertSessionHasErrors($same);
        $this->signIn('wrong1234', '01999000000')->assertSessionHasErrors($same);

        foreach (range(2, 5) as $try) {
            $this->signIn('wrong1234');
        }
        $this->signIn('sunnyday1')->assertSessionHasErrors('password');
        $this->assertGuest('customer');

        // Locked out of the password only: an SMS code still works.
        $this->post(route('portal.send'), ['login' => self::PHONE]);
        $this->post(route('portal.verify'), ['code' => $this->sentCode()])->assertRedirect(route('portal.home'));

        $this->post(route('portal.logout'));
        $this->travel(16)->minutes();
        $this->signIn('sunnyday1')->assertRedirect(route('portal.home'));
    }

    public function test_a_changed_password_signs_out_other_devices()
    {
        $this->customer->forceFill(['password' => 'sunnyday1'])->save();
        $this->signIn('sunnyday1');
        $this->get(route('portal.home'))->assertOk();

        // Changed on another device.
        Customer::query()->whereKey($this->customer->id)->update(['password' => Hash::make('rainyday2')]);
        $this->app['auth']->forgetGuards();
        $this->get(route('portal.home'))->assertRedirect(route('portal.login'));
        $this->assertGuest('customer');
    }

    public function test_the_device_that_changes_the_password_stays_signed_in()
    {
        $this->customer->forceFill(['password' => 'sunnyday1'])->save();
        $this->signIn('sunnyday1');
        $this->post(route('portal.password.code'), ['password' => 'rainyday2']);
        $this->put(route('portal.password.update'), ['password' => 'rainyday2', 'code' => $this->sentCode()])->assertSessionHasNoErrors();

        $this->app['auth']->forgetGuards();
        $this->get(route('portal.home'))->assertOk();
    }

    public function test_a_new_phone_number_clears_the_password()
    {
        $this->customer->forceFill(['password' => 'sunnyday1'])->save();
        $this->customer->update(['name' => 'New Name']);
        $this->assertNotNull($this->customer->refresh()->password);

        $this->customer->update(['phone' => '01811000000']);
        $this->assertNull($this->customer->refresh()->password);
    }

    /** @return TestResponse<Response> */
    private function signIn(string $password, string $phone = self::PHONE)
    {
        return $this->post(route('portal.login.attempt'), ['login' => $phone, 'password' => $password]);
    }

    private function sentCode(): string
    {
        $job = Queue::pushed(DeliverSms::class)->last();
        $this->assertNotNull($job);
        preg_match('/\b(\d{6})\b/', $job->text, $match);

        return $match[1];
    }
}
