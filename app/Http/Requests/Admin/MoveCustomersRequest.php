<?php

namespace App\Http\Requests\Admin;

use App\Enums\PackageStatus;
use App\Models\Package;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MoveCustomersRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Package $from */
        $from = $this->route('package');

        return [
            'package_id' => ['required', 'integer', Rule::notIn([$from->id]), Rule::exists('packages', 'id')->whereNot('status', PackageStatus::Archived->value)],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'package_id.*' => __('Choose the package they move to.'),
            'reason.required' => __('Say why, so colleagues know later.'),
        ];
    }
}
