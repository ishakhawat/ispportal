<?php

namespace App\Http\Requests\Admin;

use App\Enums\ApprovalAction;
use App\Enums\CustomerStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The ticked customers, or `all`: every one that matches the list's filters. */
class ChangeCustomersRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...($this->route('action') === ApprovalAction::BulkSms
                ? ['message' => ['required', 'string', 'max:480']]
                : ['reason' => ['required', 'string', 'max:255']]),
            'all' => ['nullable', 'boolean'],
            'ids' => ['exclude_if:all,1', 'required', 'array', 'max:100'],
            'ids.*' => ['integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(CustomerStatus::class)],
            'pop' => ['nullable', 'integer'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => __('Say why, so colleagues know later.'),
            'message.required' => __('Write the message.'),
        ];
    }
}
