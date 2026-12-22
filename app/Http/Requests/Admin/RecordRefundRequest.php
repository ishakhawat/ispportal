<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** An online payment sent back in the gateway's merchant panel. */
class RecordRefundRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reference' => ['required', 'string', 'max:100'],
        ];
    }

    public function attributes(): array
    {
        return ['reference' => __('refund transaction ID')];
    }
}
