<?php

namespace App\Http\Requests\Portal;

/** The mobile number or email, and the My account password. */
class PasswordLoginRequest extends SendCodeRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'password' => ['required', 'string', 'max:255']];
    }

    public function attributes(): array
    {
        return [...parent::attributes(), 'password' => __('password')];
    }
}
