<?php

namespace Tests\Feature\Portal;

use App\Models\Customer;
use App\Notifications\SignInCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EmailLoginTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'rahim@example.com';

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Queue::fake();
        $this->customer = Customer::factory()->create(['phone' => '01711000000', 'email' => self::EMAIL]);
    }

    public function test_a_customer_signs_in_with_a_code_sent_to_their_email()
    {
        $this->post(route('portal.send'), ['login' => ' Rahim@Example.com '])->assertRedirect(route('portal.code'));
        $this->get(route('portal.code'))->assertInertia(fn ($page) => $page->where('email', self::EMAIL)->where('ending', null));

        $code = $this->sentCode();
        // By email only: no SMS is paid for.
        Queue::assertNothingPushed();

        $this->post(route('portal.verify'), ['code' => $code === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
        $this->post(route('portal.verify'), ['code' => $code])->assertRedirect(route('portal.home'));
        $this->assertAuthenticatedAs($this->customer, 'customer');
        $this->assertGuest('web');
    }

    public function test_a_customer_signs_in_with_their_email_and_password()
    {
        $this->customer->forceFill(['password' => 'sunnyday1'])->save();
        $signIn = fn (string $email, string $password) => $this->post(route('portal.login.attempt'), ['login' => $email, 'password' => $password]);

        $signIn(self::EMAIL, 'wrong1234')->assertSessionHasErrors('password');
        $signIn('someone@example.com', 'sunnyday1')->assertSessionHasErrors('password');
        $this->assertGuest('customer');

        $signIn('RAHIM@example.com', 'sunnyday1')->assertRedirect(route('portal.home'));
        $this->assertAuthenticatedAs($this->customer, 'customer');
    }

    public function test_an_unknown_or_look_alike_email_gets_no_code()
    {
        // The same page as for a customer's email.
        $this->post(route('portal.send'), ['login' => 'someone@example.com'])->assertRedirect(route('portal.code'));
        // MySQL would find rahim@… for this one.
        $this->post(route('portal.send'), ['login' => 'rahím@example.com'])->assertSessionHasErrors('login');
        $this->post(route('portal.send'), ['login' => '%@example.com'])->assertRedirect(route('portal.code'));
        $this->post(route('portal.send'), ['login' => ['a@b.com']])->assertSessionHasErrors('login');
        Notification::assertNothingSent();
    }

    public function test_a_code_for_an_email_opens_only_connections_with_that_email()
    {
        $second = Customer::factory()->create(['phone' => '01811000000', 'email' => self::EMAIL]);
        Customer::factory()->create(['phone' => '01711000000']);

        $this->post(route('portal.send'), ['login' => self::EMAIL]);
        $this->post(route('portal.verify'), ['code' => $this->sentCode()])->assertRedirect(route('portal.choose'));
        $this->get(route('portal.choose'))->assertInertia(fn ($page) => $page->has('accounts', 2));
        $this->post(route('portal.choose.store'), ['customer' => $second->id])->assertRedirect(route('portal.home'));
    }

    public function test_the_email_is_in_the_customers_language()
    {
        $mail = (string) (new SignInCode('123456', 'Demo Net'))->toMail()->render();
        $this->assertStringContainsString('123456', $mail);
        $this->assertStringContainsString('Demo Net', $mail);

        $this->app->setLocale('bn');
        $mail = (new SignInCode('123456', 'Demo Net'))->toMail();
        $this->assertSame('123456 আপনার সাইন ইন কোড', $mail->subject);
        $this->assertStringContainsString('কারিগরি সহায়তায় Sabiha IT', (string) $mail->render());
    }

    private function sentCode(): string
    {
        $code = null;
        Notification::assertSentOnDemand(SignInCode::class, function (SignInCode $notification, array $channels, AnonymousNotifiable $to) use (&$code) {
            $code = $notification->toMail()->viewData['code'];

            return $to->routes['mail'] === self::EMAIL;
        });

        return (string) $code;
    }
}
