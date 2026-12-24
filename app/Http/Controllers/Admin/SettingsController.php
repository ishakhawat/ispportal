<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Billing\IssueInvoice;
use App\Enums\BillingCycle;
use App\Enums\Country;
use App\Enums\Currency;
use App\Enums\SettingGroup;
use App\Enums\SmsEvent;
use App\Enums\SmsProvider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Support\BillDocument;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function __construct(private readonly Settings $settings) {}

    public function edit(SettingGroup $group, BillDocument $bill): Response|RedirectResponse
    {
        // A popup on the Network & bandwidth page, not a page of its own.
        if ($group === SettingGroup::Network) {
            return to_route('admin.network');
        }

        return Inertia::render('admin/settings/'.Str::studly($group->value), [
            'settings' => $this->formValues($group),
            'canManage' => Gate::allows('manage-settings'),
            ...$this->options($group, $bill),
        ]);
    }

    public function update(UpdateSettingsRequest $request, SettingGroup $group): RedirectResponse
    {
        $this->settings->put($group, $request->values());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':screen saved.', ['screen' => $group->label()])]);

        return $group === SettingGroup::Network ? to_route('admin.network') : to_route('admin.settings.edit', $group);
    }

    /**
     * Stored values in the shape the form shows. Secrets become yes/no flags.
     *
     * @return array<string, mixed>
     */
    private function formValues(SettingGroup $group): array
    {
        $values = $this->settings->get($group);

        return match ($group) {
            SettingGroup::Company => [
                ...collect($values)->except('logo_path')->all(),
                'logo_url' => $values['logo_path'] ? Storage::disk('public')->url($values['logo_path']) : null,
            ],
            SettingGroup::Billing => [
                ...$values,
                'late_fee' => Money::toDecimal($values['late_fee']),
                'reconnection_fee' => Money::toDecimal($values['reconnection_fee']),
            ],
            SettingGroup::Tax => [...$values, 'vat_rate' => rtrim(rtrim(Money::toDecimal($values['vat_rate']), '0'), '.')],
            SettingGroup::Sms => [
                ...collect($values)->except('api_key')->all(),
                'has_api_key' => filled($values['api_key']),
            ],
            default => $values,
        };
    }

    /**
     * Choices each screen needs for its select boxes.
     *
     * @return array<string, mixed>
     */
    private function options(SettingGroup $group, BillDocument $bill): array
    {
        $currency = Currency::from($this->settings->get(SettingGroup::Region)['currency']);

        return match ($group) {
            SettingGroup::Region => [
                'countries' => Country::options(),
                'currencies' => Currency::options(),
                'timezones' => collect(Country::cases())->mapWithKeys(fn (Country $c) => [$c->value => $c->timezones()]),
                'locales' => [['value' => 'en', 'label' => 'English'], ['value' => 'bn', 'label' => 'বাংলা (Bangla)']],
            ],
            SettingGroup::Billing => ['cycles' => BillingCycle::options(), 'currencySymbol' => $currency->symbol(), 'billDaysBefore' => IssueInvoice::DAYS_BEFORE],
            SettingGroup::Tax => ['currencySymbol' => $currency->symbol(), 'example' => $bill->example(100000)],
            SettingGroup::Sms => [
                'providers' => SmsProvider::options(),
                'events' => collect(SmsEvent::cases())->map(fn (SmsEvent $e) => [
                    'value' => $e->value,
                    'label' => $e->label(),
                    'description' => $e->description(),
                    'placeholders' => $e->placeholders(),
                    'required' => $e->required(),
                ]),
            ],
            default => [],
        };
    }
}
