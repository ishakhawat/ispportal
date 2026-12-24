<?php

namespace App\Http\Requests;

use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Quick pay, without signing in: the customer ID and the mobile number on the
 * account must both match, so nobody can look up a stranger's bill by guessing IDs.
 */
class QuickPayRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');

        // Digits only: "----------" would otherwise match every phone.
        $this->merge(['phone' => is_string($phone) ? preg_replace('/\D/', '', $phone) : '']);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30'],
            'phone' => ['required', 'digits_between:10,15'],
        ];
    }

    public function messages(): array
    {
        return ['phone.digits_between' => __('Type the mobile number on your account, e.g. 01711000000.')];
    }

    public function attributes(): array
    {
        return ['code' => __('customer ID'), 'phone' => __('mobile number')];
    }

    /** The customer both fields point at, or null. Phones match on their last 10 digits, with or without +88. */
    public function customer(): ?Customer
    {
        return Customer::query()
            ->where('code', strtoupper(trim($this->string('code')->toString())))
            ->where('phone', 'like', '%'.substr($this->string('phone')->toString(), -10))
            ->first();
    }
}
