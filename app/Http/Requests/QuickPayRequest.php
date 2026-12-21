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
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^[\d\s+\-]{10,20}$/'],
        ];
    }

    public function messages(): array
    {
        return ['phone.regex' => __('Type the mobile number on your account, e.g. 01711000000.')];
    }

    public function attributes(): array
    {
        return ['code' => __('customer ID'), 'phone' => __('mobile number')];
    }

    /** The customer both fields point at, or null. Phones match on their last 10 digits, with or without +88. */
    public function customer(): ?Customer
    {
        $digits = substr((string) preg_replace('/\D/', '', $this->string('phone')->toString()), -10);

        return Customer::query()
            ->where('code', strtoupper(trim($this->string('code')->toString())))
            ->where('phone', 'like', '%'.$digits)
            ->first();
    }
}
