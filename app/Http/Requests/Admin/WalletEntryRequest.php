<?php

namespace App\Http\Requests\Admin;

use App\Enums\WalletEntryKind;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Money staff put in or take out of a reseller's wallet by hand. */
class WalletEntryRequest extends FormRequest
{
    private const TOP_UP = 'top_up';

    private const ADD = 'add';

    private const TAKE_OUT = 'take_out';

    /** @return list<array{value: string, label: string, hint: string}> */
    public static function types(): array
    {
        return [
            ['value' => self::TOP_UP, 'label' => 'Top-up', 'hint' => 'The reseller paid you.'],
            ['value' => self::TAKE_OUT, 'label' => 'Take out', 'hint' => 'You paid the reseller, or are taking back a mistake.'],
            ['value' => self::ADD, 'label' => 'Correction', 'hint' => 'Adds money to put a mistake right.'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(array_column(self::types(), 'value'))],
            'amount' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'reference' => ['nullable', 'required_if:type,'.self::TOP_UP, 'string', 'max:100'],
            'note' => ['nullable', 'required_unless:type,'.self::TOP_UP, 'string', 'max:255'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isEmpty() && $this->amount() === 0) {
                $validator->errors()->add('amount', __('Enter an amount above zero.'));
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'amount.regex' => __('Enter an amount like 1000 or 999.50.'),
            'reference.required_if' => __('Enter the receipt or transaction number.'),
            'note.required_unless' => __('Write why, for the activity log.'),
        ];
    }

    public function kind(): WalletEntryKind
    {
        return $this->input('type') === self::TOP_UP ? WalletEntryKind::TopUp : WalletEntryKind::Correction;
    }

    /** Negative when money leaves the wallet. */
    public function amount(): int
    {
        $amount = Money::toMinor($this->string('amount')->toString());

        return $this->input('type') === self::TAKE_OUT ? -$amount : $amount;
    }
}
