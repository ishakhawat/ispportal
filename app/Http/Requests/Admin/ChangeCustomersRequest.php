<?php

namespace App\Http\Requests\Admin;

use App\Enums\ApprovalAction;
use App\Enums\CustomerStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The ticked customers, or `all`: every one that matches the list's filters. */
class ChangeCustomersRequest extends FormRequest
{
    /** The status button for customers who should be online but are not. */
    public const OFFLINE = 'offline';

    /** The status button for customers whose paid time ends in a few days. */
    public const ENDING = 'ending';

    /**
     * The list's filters. The list and "select all that match" must read them the same way.
     *
     * @return array<string, mixed>
     */
    public static function filters(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([self::OFFLINE, self::ENDING, ...array_column(CustomerStatus::cases(), 'value')])],
            'pop' => ['nullable', 'integer'],
        ];
    }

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
            ...self::filters(),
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
