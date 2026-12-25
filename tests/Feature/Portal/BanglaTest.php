<?php

namespace Tests\Feature\Portal;

use App\Enums\SettingGroup;
use App\Models\Customer;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class BanglaTest extends TestCase
{
    use RefreshDatabase;

    /** Server code whose messages customers read. */
    private const PHP_FILES = [
        'app/Actions/Billing/CompleteCheckout.php', 'app/Actions/Billing/StartCheckout.php', 'app/Actions/Packages/UpgradePackage.php',
        'app/Actions/Support', 'app/Enums/ConnectionType.php', 'app/Enums/CustomerStatus.php', 'app/Enums/InvoiceStatus.php',
        'app/Enums/PaymentGateway.php', 'app/Enums/TicketCategory.php', 'app/Enums/TicketStatus.php', 'app/Http/Controllers/Pay',
        'app/Http/Controllers/Portal', 'app/Http/Requests/Portal', 'app/Http/Requests/QuickPayRequest.php',
        'app/Http/Requests/TicketMessageRequest.php', 'app/Models/Invoice.php', 'app/Models/TicketMessage.php', 'app/Notifications/SignInCode.php', 'app/Support/OneTimeCode.php',
        'resources/views/mail/sign-in-code.blade.php',
    ];

    public function test_every_text_a_customer_sees_has_a_bangla_translation()
    {
        $quoted = '(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")';
        $english = [];

        foreach ([resource_path('js')] as $folder) {
            foreach (File::allFiles($folder) as $file) {
                preg_match_all('/\bt\(\s*'.$quoted.'/', $file->getContents(), $calls);
                array_push($english, ...$calls[1]);

                // Sign-in and quick pay pages give CustomerAuthLayout their title and description.
                if (preg_match('~pages/(pay|portal/auth)/~', $file->getPathname())) {
                    preg_match('/defineOptions\(\{.*?\}\);/s', $file->getContents(), $options);
                    preg_match_all('/(?:title|description):\s*'.$quoted.'/', $options[0] ?? '', $titles);
                    array_push($english, ...$titles[1]);
                }
            }
        }

        foreach (self::PHP_FILES as $path) {
            foreach (is_dir(base_path($path)) ? File::allFiles(base_path($path)) : [base_path($path)] as $file) {
                preg_match_all('/__\(\s*'.$quoted.'/', File::get((string) $file), $calls);
                array_push($english, ...$calls[1]);
            }
        }

        $english = array_unique(array_map(fn (string $text) => stripslashes(substr($text, 1, -1)), $english));
        $bangla = File::getRequire(lang_path('bn/customer.php'));

        $this->assertGreaterThan(150, count($english));
        $this->assertSame([], array_values(array_diff($english, array_keys($bangla))), 'Add these to lang/bn/customer.php');

        foreach ($english as $text) {
            preg_match_all('/:[a-z]+/', $text, $wanted);
            preg_match_all('/:[a-z]+/', $bangla[$text], $given);
            $this->assertEqualsCanonicalizing($wanted[0], $given[0], $text);
        }
    }

    public function test_customer_pages_follow_the_picked_language_and_the_console_stays_english()
    {
        // The page carries the Bangla words for Vue, and only when it is in Bangla.
        $this->get('/portal/login')->assertSee('lang="en"', false)->assertDontSee('id="words"', false);
        $page = $this->withUnencryptedCookie('locale', 'bn')->get('/portal/login')->assertSee('lang="bn"', false)->getContent();
        preg_match('~id="words">(.*?)</script>~s', $page, $words);
        $this->assertSame('এখনই পেমেন্ট করুন', json_decode($words[1], true)['Pay now']);
        $this->withUnencryptedCookie('locale', 'bn')->get('/login')->assertSee('lang="en"', false);
        $this->withUnencryptedCookie('locale', '../../etc')->get('/pay')->assertSee('lang="en"', false);
        $this->withUnencryptedCookie('locale', 'bn')->post('/portal/login', ['login' => ''])->assertSessionHasErrors(['login' => 'মোবাইল নম্বর বা ইমেইল দিন।']);

        // Without a pick, the language in Settings › Country & currency.
        app(Settings::class)->put(SettingGroup::Region, ['locale' => 'bn']);
        $this->unencryptedCookies = [];
        $this->get('/pay')->assertSee('lang="bn"', false);
        $this->withUnencryptedCookie('locale', 'en')->get('/pay')->assertSee('lang="en"', false);
    }

    public function test_statuses_and_dates_on_portal_pages_are_in_bangla()
    {
        $customer = Customer::factory()->create(['expires_at' => '2027-02-01']);
        $this->actingAs($customer, 'customer')->withUnencryptedCookie('locale', 'bn')->get(route('portal.home'))
            ->assertInertia(fn ($page) => $page->where('account.status.label', 'চালু')->where('account.paid_until', fn (string $date) => ! str_contains($date, 'Feb') && str_starts_with($date, '1 ')));
    }
}
