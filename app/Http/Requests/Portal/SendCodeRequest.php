<?php

namespace App\Http\Requests\Portal;

use Illuminate\Foundation\Http\FormRequest;

/** The mobile number a customer signs in with. */
class SendCodeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['phone' => preg_replace('/\D/', '', (string) $this->input('phone'))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['phone' => ['required', 'digits_between:10,15']];
    }

    public function messages(): array
    {
        return ['phone.digits_between' => __('Type the mobile number on your account, e.g. 01711000000.')];
    }

    public function attributes(): array
    {
        return ['phone' => __('mobile number')];
    }

    /** The last 10 digits, so 01711000000 and +8801711000000 are the same number. */
    public function phone(): string
    {
        return substr($this->string('phone')->toString(), -10);
    }
}
