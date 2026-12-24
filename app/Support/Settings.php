<?php

namespace App\Support;

use App\Enums\AuditAction;
use App\Enums\Currency;
use App\Enums\SettingGroup;
use App\Enums\SmsEvent;
use App\Models\AuditLog;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * Typed access to the settings screens. Bound as a scoped singleton, so each
 * request reads a group at most once and nothing decrypted is kept in a cache.
 */
class Settings
{
    /** @var array<string, array<string, mixed>> */
    private array $loaded = [];

    /**
     * Saved values over the defaults, so a newly added key always has a value.
     *
     * @return array<string, mixed>
     */
    public function get(SettingGroup $group): array
    {
        if (! isset($this->loaded[$group->value])) {
            $values = array_replace($group->defaults(), Setting::firstWhere('group', $group)->values ?? []);

            // A message added after the SMS page was saved would otherwise never be sent.
            if ($group === SettingGroup::Sms) {
                $values['events'] += SmsEvent::defaults();
            }

            $this->loaded[$group->value] = $values;
        }

        return $this->loaded[$group->value];
    }

    /**
     * The company name and logo shown in the sidebar, on sign-in pages and in emails.
     *
     * @return array{name: string, logo_url: string|null}
     */
    public function brand(): array
    {
        $company = $this->get(SettingGroup::Company);

        return [
            'name' => $company['name'],
            'logo_url' => $company['logo_path'] ? Storage::disk('public')->url($company['logo_path']) : null,
        ];
    }

    /** The currency every amount is shown in (Settings › Country & currency). */
    public function currency(): Currency
    {
        return Currency::from($this->get(SettingGroup::Region)['currency']);
    }

    /** The time now in the company's time zone (night boost windows are in it). */
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now($this->get(SettingGroup::Region)['timezone']);
    }

    /**
     * Saves the given keys of a group and logs what changed. Secret values are
     * logged only as "changed", never as text.
     *
     * @param  array<string, mixed>  $values
     */
    public function put(SettingGroup $group, array $values): void
    {
        $before = $this->get($group);
        $after = array_replace($before, $values);

        $setting = Setting::firstOrNew(['group' => $group]);
        $setting->values = $after;
        $setting->save();

        $this->loaded[$group->value] = $after;

        [$loggedBefore, $loggedAfter] = $this->changedOnly($group, $before, $after);

        if ($loggedAfter !== []) {
            AuditLog::record(AuditAction::SettingsUpdated, $setting, $loggedBefore, $loggedAfter);
        }
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function changedOnly(SettingGroup $group, array $before, array $after): array
    {
        $old = [];
        $new = [];

        foreach ($after as $key => $value) {
            if (($before[$key] ?? null) === $value) {
                continue;
            }

            $secret = in_array($key, $group->secretKeys(), true);
            $old[$key] = $secret ? null : ($before[$key] ?? null);
            $new[$key] = $secret ? __('(changed)') : $value;
        }

        return [$old, $new];
    }
}
