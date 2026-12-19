<?php

namespace App\Http\Requests\Admin;

use App\Enums\AfterLimit;
use App\Enums\BoostNights;
use App\Enums\BoostSpeed;
use App\Enums\PackageStatus;
use App\Enums\PackageType;
use App\Models\Package;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The package editor. Speeds are typed in whole Mbps and prices in taka;
 * values() turns them into kbps and paisa.
 */
class SavePackageRequest extends FormRequest
{
    private const AMOUNT = 'regex:/^\d{1,9}(\.\d{1,2})?$/';

    private const MAX_MBPS = 100000;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $package = $this->route('package');

        return [
            'name' => ['required', 'string', 'max:60', Rule::unique('packages')->ignore($package instanceof Package ? $package->id : null)],
            'type' => ['required', Rule::enum(PackageType::class)],
            'status' => ['required', Rule::enum(PackageStatus::class)],
            'download_mbps' => ['required', 'integer', 'between:1,'.self::MAX_MBPS],
            'upload_mbps' => ['required', 'integer', 'between:1,'.self::MAX_MBPS],
            'burst_mbps' => ['nullable', 'integer', 'gt:download_mbps', 'max:'.self::MAX_MBPS],
            'burst_seconds' => ['nullable', 'required_with:burst_mbps', 'integer', 'between:1,300'],
            'night_boost' => ['required', 'boolean'],
            'night_start' => ['nullable', 'required_if_accepted:night_boost', 'date_format:H:i'],
            'night_end' => ['nullable', 'required_if_accepted:night_boost', 'date_format:H:i', 'different:night_start'],
            'night_speed' => ['nullable', 'required_if_accepted:night_boost', Rule::enum(BoostSpeed::class)],
            'night_days' => ['nullable', 'required_if_accepted:night_boost', Rule::enum(BoostNights::class)],
            'price' => ['required', self::AMOUNT],
            'reseller_price' => ['nullable', self::AMOUNT],
            'fair_use_gb' => ['nullable', 'integer', 'between:1,1000000'],
            'after_limit' => ['nullable', 'required_with:fair_use_gb', Rule::enum(AfterLimit::class)],
            'self_upgrade' => ['required', 'boolean'],
            'regions' => ['nullable', 'array'],
            'regions.*' => ['integer', 'distinct', 'exists:regions,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'burst_mbps.gt' => __('Burst must be faster than the download speed.'),
            'night_end.different' => __('The boost must end at a different time than it starts.'),
            'price.regex' => __('Enter an amount like 1000 or 999.50.'),
            'reseller_price.regex' => __('Enter an amount like 1000 or 999.50.'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || ! $this->filled('reseller_price')) {
                return;
            }

            if (Money::toMinor($this->string('reseller_price')->toString()) > Money::toMinor($this->string('price')->toString())) {
                $validator->errors()->add('reseller_price', __('The reseller price cannot be above the customer price.'));
            }
        }];
    }

    /**
     * The validated fields as stored on the package. Switched-off options are
     * cleared, so an old burst or boost can never come back by accident.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $burst = $this->filled('burst_mbps');
        $boost = $this->boolean('night_boost');
        $fairUse = $this->filled('fair_use_gb');

        return [
            'name' => $this->string('name')->trim()->toString(),
            'type' => $this->enum('type', PackageType::class),
            'status' => $this->enum('status', PackageStatus::class),
            'download_kbps' => $this->integer('download_mbps') * 1000,
            'upload_kbps' => $this->integer('upload_mbps') * 1000,
            'burst_kbps' => $burst ? $this->integer('burst_mbps') * 1000 : null,
            'burst_seconds' => $burst ? $this->integer('burst_seconds') : null,
            'night_boost' => $boost,
            'night_start' => $boost ? $this->string('night_start')->toString() : null,
            'night_end' => $boost ? $this->string('night_end')->toString() : null,
            'night_speed' => $boost ? $this->enum('night_speed', BoostSpeed::class) : null,
            'night_days' => $boost ? $this->enum('night_days', BoostNights::class) : null,
            'price' => Money::toMinor($this->string('price')->toString()),
            'reseller_price' => $this->filled('reseller_price') ? Money::toMinor($this->string('reseller_price')->toString()) : null,
            'fair_use_gb' => $fairUse ? $this->integer('fair_use_gb') : null,
            'after_limit' => $fairUse ? $this->enum('after_limit', AfterLimit::class) : null,
            'self_upgrade' => $this->boolean('self_upgrade'),
        ];
    }

    /**
     * @return list<int>
     */
    public function regionIds(): array
    {
        return array_values(array_map('intval', (array) $this->validated('regions', [])));
    }
}
