<?php

namespace App\Http\Requests\Portal;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One of the connections on the phone that was just verified, and no other. */
class ChooseAccountRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['customer' => ['required', 'integer', Rule::in((array) $this->session()->get('portal.choices', []))]];
    }
}
