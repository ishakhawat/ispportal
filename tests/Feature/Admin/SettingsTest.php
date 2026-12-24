<?php

namespace Tests\Feature\Admin;

use App\Enums\AuditAction;
use App\Enums\PaymentGateway;
use App\Enums\SettingGroup;
use App\Enums\SmsEvent;
use App\Models\AuditLog;
use App\Models\PaymentMethod;
use App\Models\Router;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'sk_live_do_not_leak_8f2c';

    private function owner(): User
    {
        return User::factory()->owner()->create();
    }

    /** @return array<string, mixed> */
    private function settings(SettingGroup $group): array
    {
        // A fresh instance: the scoped one may still hold values from an earlier request.
        return (new Settings)->get($group);
    }

    public function test_view_only_staff_see_settings_but_cannot_change_them()
    {
        $manager = $this->staffWithRole('Manager');

        $this->actingAs($manager)
            ->get(route('admin.settings.edit', 'billing'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/settings/Billing')
                ->where('canManage', false));

        $this->put(route('admin.settings.update', 'billing'), [])->assertForbidden();
        $this->put(route('admin.settings.payment-methods.update', 'bkash'), [])->assertForbidden();
    }

    public function test_staff_without_settings_access_cannot_open_them()
    {
        $this->actingAs($this->staffWithRole('Billing officer'))
            ->get(route('admin.settings.payment-methods.index'))
            ->assertForbidden();
    }

    public function test_unknown_settings_screen_is_not_found()
    {
        $this->actingAs($this->owner())->get('/admin/settings/secrets')->assertNotFound();
    }

    public function test_billing_amounts_are_stored_in_paisa_and_shown_as_typed()
    {
        $this->actingAs($this->owner())
            ->put(route('admin.settings.update', 'billing'), [
                'cycle' => 'fixed_day',
                'billing_day' => '5',
                'grace_days' => '3',
                'reminder_days' => '2',
                'late_fee' => '99.5',
                'reconnection_fee' => '200',
                'prorate_upgrades' => '0',
            ])
            ->assertRedirect(route('admin.settings.edit', 'billing'))
            ->assertSessionHasNoErrors();

        $billing = $this->settings(SettingGroup::Billing);
        $this->assertSame(9950, $billing['late_fee']);
        $this->assertSame(20000, $billing['reconnection_fee']);
        $this->assertSame(5, $billing['billing_day']);
        $this->assertFalse($billing['prorate_upgrades']);

        $this->get(route('admin.settings.edit', 'billing'))->assertInertia(fn (Assert $page) => $page
            ->where('settings.late_fee', '99.50')
            ->where('currencySymbol', '৳'));

        $log = AuditLog::firstWhere('action', AuditAction::SettingsUpdated);
        $this->assertSame(9950, $log->after['late_fee']);
        $this->assertSame(0, $log->before['late_fee']);
        $this->assertArrayNotHasKey('cycle', $log->after, 'Unchanged values are not logged.');
    }

    public function test_billing_rejects_unsafe_values()
    {
        $this->actingAs($this->owner())
            ->put(route('admin.settings.update', 'billing'), [
                'cycle' => 'weekly',
                'billing_day' => '31',
                'grace_days' => '-1',
                'reminder_days' => '5',
                'late_fee' => '1,000',
                'reconnection_fee' => '1.005',
                'prorate_upgrades' => 'maybe',
            ])
            ->assertSessionHasErrors(['cycle', 'billing_day', 'grace_days', 'reminder_days', 'late_fee', 'reconnection_fee', 'prorate_upgrades']);

        $this->assertSame(0, $this->settings(SettingGroup::Billing)['late_fee']);
    }

    public function test_vat_rate_is_stored_in_basis_points_and_capped_at_100()
    {
        $tax = ['vat_enabled' => '1', 'prices_include_vat' => '1', 'invoice_prefix' => ' bill '];

        $this->actingAs($this->owner())
            ->put(route('admin.settings.update', 'tax'), [...$tax, 'vat_rate' => '100.5'])
            ->assertSessionHasErrors('vat_rate');

        $this->put(route('admin.settings.update', 'tax'), [...$tax, 'vat_rate' => '7.5'])->assertSessionHasNoErrors();

        $saved = $this->settings(SettingGroup::Tax);
        $this->assertSame(750, $saved['vat_rate']);
        $this->assertSame('BILL', $saved['invoice_prefix']);

        $this->get(route('admin.settings.edit', 'tax'))->assertInertia(fn (Assert $page) => $page->where('settings.vat_rate', '7.5'));

        $this->put(route('admin.settings.update', 'tax'), [...$tax, 'vat_rate' => '0'])->assertSessionHasErrors('vat_rate');
        $this->put(route('admin.settings.update', 'tax'), [...$tax, 'vat_enabled' => '0', 'vat_rate' => '0'])->assertSessionHasNoErrors();
    }

    public function test_the_tax_page_shows_an_example_bill_numbered_like_a_real_one_and_saves_none()
    {
        $this->travelTo('2026-12-24 12:00');

        $this->actingAs($this->owner())->get(route('admin.settings.edit', 'tax'))->assertInertia(fn (Assert $page) => $page
            ->where('example.number', 'INV-2701-000123')
            ->where('example.period', '1 Jan – 31 Jan 2027')
            ->where('example.total', '৳1,000.00'));

        $this->assertDatabaseEmpty('invoices');
        $this->assertDatabaseEmpty('customers');
    }

    public function test_time_zone_must_belong_to_the_chosen_country()
    {
        $this->actingAs($this->owner())
            ->put(route('admin.settings.update', 'region'), [
                'country' => 'BD', 'currency' => 'BDT', 'timezone' => 'Asia/Kolkata', 'locale' => 'en',
            ])
            ->assertSessionHasErrors('timezone');

        $this->put(route('admin.settings.update', 'region'), [
            'country' => 'IN', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'locale' => 'bn',
        ])->assertSessionHasNoErrors();

        $this->assertSame('INR', $this->settings(SettingGroup::Region)['currency']);
    }

    public function test_sms_api_key_is_encrypted_never_sent_back_and_kept_when_left_blank()
    {
        $sms = [
            'provider' => 'ssl_wireless',
            'sender_id' => 'MyISP',
            'events' => [...SmsEvent::defaults(), 'invoice_issued' => ['enabled' => '0', 'template' => 'Bill {amount}']],
        ];

        $this->actingAs($this->owner())
            ->put(route('admin.settings.update', 'sms'), [...$sms, 'api_key' => self::SECRET])
            ->assertSessionHasNoErrors();

        $this->put(route('admin.settings.update', 'sms'), [...$sms, 'api_key' => ''])->assertSessionHasNoErrors();

        $saved = $this->settings(SettingGroup::Sms);
        $this->assertSame(self::SECRET, $saved['api_key']);
        $this->assertFalse($saved['events']['invoice_issued']['enabled']);

        $this->assertStringNotContainsString(self::SECRET, (string) DB::table('settings')->value('values'));
        $this->assertStringNotContainsString(self::SECRET, DB::table('audit_logs')->pluck('after')->implode(' '));

        $this->get(route('admin.settings.edit', 'sms'))
            ->assertDontSee(self::SECRET)
            ->assertInertia(fn (Assert $page) => $page
                ->where('settings.has_api_key', true)
                ->missing('settings.api_key'));
    }

    public function test_sms_rejects_unknown_or_missing_messages()
    {
        $this->actingAs($this->owner())
            ->put(route('admin.settings.update', 'sms'), [
                'provider' => 'log',
                'events' => [...SmsEvent::defaults(), 'send_everyone_a_promo' => ['enabled' => '1', 'template' => 'Hi']],
            ])
            ->assertSessionHasErrors('events');

        $this->put(route('admin.settings.update', 'sms'), [
            'provider' => 'log',
            'events' => ['invoice_issued' => ['enabled' => '1', 'template' => 'Hi']],
        ])->assertSessionHasErrors('events.due_reminder.template');
    }

    public function test_a_real_sms_provider_needs_its_own_key_and_a_sender_id()
    {
        $sms = ['sender_id' => 'MyISP', 'events' => SmsEvent::defaults()];
        $url = route('admin.settings.update', 'sms');

        $this->actingAs($this->owner())
            ->put($url, ['provider' => 'ssl_wireless', 'events' => $sms['events']])
            ->assertSessionHasErrors(['api_key', 'sender_id']);

        $this->put($url, [...$sms, 'provider' => 'ssl_wireless', 'api_key' => self::SECRET])->assertSessionHasNoErrors();
        $this->put($url, [...$sms, 'provider' => 'bulksmsbd'])->assertSessionHasErrors('api_key');
        $this->assertSame('ssl_wireless', $this->settings(SettingGroup::Sms)['provider']);

        $this->put($url, ['provider' => 'log', 'events' => $sms['events']])->assertSessionHasNoErrors();
    }

    public function test_sms_refuses_words_nothing_fills_in_and_a_sign_in_message_without_the_code()
    {
        $this->actingAs($this->owner());
        $save = fn (string $event, string $text) => $this->put(route('admin.settings.update', 'sms'), [
            'provider' => 'log',
            'events' => [...SmsEvent::defaults(), $event => ['enabled' => '1', 'template' => $text]],
        ]);

        $save('restored', 'Dear {naem}')->assertSessionHasErrors('events.restored.template');
        $save('restored', 'Paid {amount}')->assertSessionHasErrors('events.restored.template');
        $save('login_code', 'Welcome {name}')->assertSessionHasErrors('events.login_code.template');
        $save('login_code', '{code} is your code')->assertSessionHasNoErrors();
    }

    public function test_network_addresses_are_checked_and_logged()
    {
        $noc = $this->staffWithRole('NOC engineer');
        $router = Router::factory()->create(['connection' => 'wireguard', 'host' => '10.99.0.9', 'wireguard_key' => str_repeat('r', 43).'=']);
        $good = [
            'portal_address' => '10.0.0.5', 'radius_address' => '', 'public_address' => '8.8.4.4',
            'wireguard_address' => '10.99.0.1/24', 'wireguard_port' => '51820', 'wireguard_public_key' => str_repeat('s', 43).'=',
        ];
        $save = fn (array $changed = []) => $this->put(route('admin.settings.update', 'network'), [...$good, ...$changed]);
        $this->actingAs($this->staffWithRole('Owner'));

        foreach ([
            ['portal_address', '8.8.8.8'], ['portal_address', '127.0.0.1'], ['portal_address', $router->host], ['radius_address', 'radius.local'],
            ['public_address', '10.0.0.5'], ['wireguard_port', '0'],
            ['wireguard_public_key', 'short'], ['wireguard_public_key', $router->wireguard_key],
            // Not a size, a public network, the network's own address, a router's address, a network without that router, none at all.
            ['wireguard_address', '10.99.0.1'], ['wireguard_address', '10.99.0.1/24; reboot'], ['wireguard_address', '8.8.8.1/24'],
            ['wireguard_address', '10.99.0.0/24'], ['wireguard_address', '10.99.0.9/24'], ['wireguard_address', '10.98.0.1/24'], ['wireguard_address', ''],
        ] as [$field, $value]) {
            $save([$field => $value])->assertSessionHasErrors($field);
        }

        // Nor can an address be cleared while a router needs it; the WireGuard one does not use the private address.
        $save(['public_address' => ''])->assertSessionHasErrors('public_address');
        $save(['wireguard_public_key' => ''])->assertSessionHasErrors('wireguard_public_key');
        $lan = Router::factory()->create(['connection' => 'lan']);
        $save(['portal_address' => ''])->assertSessionHasErrors('portal_address');
        $lan->delete();
        $save(['portal_address' => ''])->assertSessionHasNoErrors();

        $this->assertNull($this->settings(SettingGroup::Network)['portal_address']);

        $save()->assertSessionHasNoErrors()->assertRedirect(route('admin.network'));
        $saved = $this->settings(SettingGroup::Network);
        $this->assertSame(['10.0.0.5', null, 51820], [$saved['portal_address'], $saved['radius_address'], $saved['wireguard_port']]);
        $this->assertSame('10.0.0.5', AuditLog::where('action', AuditAction::SettingsUpdated)->latest('id')->firstOrFail()->after['portal_address']);

        // A popup on the Network page, only for staff who may see settings.
        $this->get(route('admin.settings.edit', 'network'))->assertRedirect(route('admin.network'));
        $this->get(route('admin.network'))->assertInertia(fn (Assert $page) => $page->where('settings.portal_address', '10.0.0.5')->where('canManageSettings', true));
        $this->actingAs($noc)->put(route('admin.settings.update', 'network'), $good)->assertForbidden();
        $this->get(route('admin.network'))->assertInertia(fn (Assert $page) => $page->where('settings', null)->where('canManageSettings', false));
    }

    public function test_logo_is_saved_on_its_own_redrawn_as_png_and_the_old_one_removed()
    {
        Storage::fake('public');

        $this->actingAs($this->owner())
            ->put(route('admin.settings.update', 'company'), ['name' => 'Dhaka Net'])
            ->assertSessionHasNoErrors();
        $this->post(route('admin.settings.company.logo.update'), ['logo' => UploadedFile::fake()->image('logo.jpg', 1200, 600)])
            ->assertSessionHasNoErrors();

        $first = $this->settings(SettingGroup::Company)['logo_path'];
        Storage::disk('public')->assertExists($first);
        $this->assertStringEndsWith('.png', $first);
        $this->assertSame([512, 256], array_slice(getimagesizefromstring(Storage::disk('public')->get($first)), 0, 2));

        // Saving the details keeps the logo.
        $this->put(route('admin.settings.update', 'company'), ['name' => 'Dhaka Net 2']);
        $this->assertSame($first, $this->settings(SettingGroup::Company)['logo_path']);

        $this->post(route('admin.settings.company.logo.update'), ['logo' => UploadedFile::fake()->image('new.png', 64, 64)]);
        Storage::disk('public')->assertMissing($first);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('company.name', 'Dhaka Net 2')
            ->where('company.logo_url', fn (string $url) => str_contains($url, '/storage/branding/')));

        $this->delete(route('admin.settings.company.logo.destroy'));
        $this->assertNull($this->settings(SettingGroup::Company)['logo_path']);
        $this->assertSame([], Storage::disk('public')->allFiles('branding'));
    }

    public function test_logo_must_be_a_real_raster_image_from_staff_who_manage_settings()
    {
        Storage::fake('public');
        $manager = $this->staffWithRole('Manager');

        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $disguised = UploadedFile::fake()->createWithContent('logo.png', '<?php echo "hi";');

        $this->actingAs($this->staffWithRole('Owner'));

        foreach ([$svg, $disguised, null] as $file) {
            $this->post(route('admin.settings.company.logo.update'), ['logo' => $file])->assertSessionHasErrors('logo');
        }

        // The Manager role sees settings but does not change them.
        $this->actingAs($manager);
        $this->post(route('admin.settings.company.logo.update'), ['logo' => UploadedFile::fake()->image('new.png', 64, 64)])->assertForbidden();
        $this->delete(route('admin.settings.company.logo.destroy'))->assertForbidden();

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_payment_method_needs_every_credential_before_it_can_be_switched_on()
    {
        $this->actingAs($this->owner())
            ->put(route('admin.settings.payment-methods.update', 'sslcommerz'), [
                'enabled' => '1', 'mode' => 'sandbox', 'credentials' => ['store_id' => 'test_store'],
            ])
            ->assertSessionHasErrors('credentials.store_password');

        $this->assertFalse(PaymentMethod::for(PaymentGateway::SslCommerz)->enabled);
    }

    public function test_payment_credentials_are_encrypted_hidden_and_kept_when_left_blank()
    {
        $route = route('admin.settings.payment-methods.update', 'sslcommerz');

        $this->actingAs($this->owner())->put($route, [
            'enabled' => '1', 'mode' => 'live',
            'credentials' => ['store_id' => 'mystore', 'store_password' => self::SECRET],
        ])->assertSessionHasNoErrors();

        // Saving again with blank fields switches it off but keeps the credentials.
        $this->put($route, ['enabled' => '0', 'mode' => 'live', 'credentials' => ['store_id' => '', 'store_password' => '']])
            ->assertSessionHasNoErrors();

        $method = PaymentMethod::for(PaymentGateway::SslCommerz);
        $this->assertFalse($method->enabled);
        $this->assertSame(self::SECRET, $method->credentials['store_password']);
        $this->assertStringNotContainsString(self::SECRET, (string) DB::table('payment_methods')->value('credentials'));
        $this->assertStringNotContainsString(self::SECRET, DB::table('audit_logs')->pluck('after')->implode(' '));

        $this->get(route('admin.settings.payment-methods.index'))
            ->assertDontSee(self::SECRET)
            ->assertInertia(fn (Assert $page) => $page
                ->where('methods.2.gateway', 'sslcommerz')
                ->where('methods.2.fields.1.is_set', true)
                ->where('methods.2.mode', 'live'));

        $log = AuditLog::where('action', AuditAction::PaymentMethodUpdated)->oldest('id')->first();
        $this->assertSame('(changed)', $log->after['store_password']);
    }

    public function test_payment_credentials_reject_fields_the_gateway_does_not_have()
    {
        $this->actingAs($this->owner())
            ->put(route('admin.settings.payment-methods.update', 'bkash'), [
                'enabled' => '0', 'mode' => 'sandbox', 'credentials' => ['webhook_url' => 'https://evil.example'],
            ])
            ->assertSessionHasErrors('credentials');
    }
}
