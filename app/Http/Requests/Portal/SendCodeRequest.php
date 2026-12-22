<?php

namespace App\Http\Requests\Portal;

use Illuminate\Foundation\Http\FormRequest;

/** The mobile number or email a customer signs in with. */
class SendCodeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $typed = $this->input('login');
        $typed = is_string($typed) ? trim($typed) : '';

        $this->merge(['login' => str_contains($typed, '@') ? strtolower($typed) : preg_replace('/\D/', '', $typed)]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // ASCII only, as in SaveCustomerRequest: MySQL finds joe@… when asked for joé@….
        return ['login' => ['required', ...($this->byEmail() ? ['ascii', 'email', 'max:255'] : ['digits_between:10,15'])]];
    }

    public function messages(): array
    {
        $message = __('Type the mobile number or email on your account, e.g. 01711000000.');

        return ['login.digits_between' => $message, 'login.ascii' => $message, 'login.email' => $message, 'login.max' => $message];
    }

    public function attributes(): array
    {
        return ['login' => __('mobile number or email')];
    }

    public function byEmail(): bool
    {
        return $this->string('login')->contains('@');
    }

    /** The email, or the last 10 digits, so 01711000000 and +8801711000000 are the same number. */
    public function login(): string
    {
        $login = $this->string('login')->toString();

        return $this->byEmail() ? $login : substr($login, -10);
    }
}
