<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Portal\OpenTicketRequest as CustomerRequest;

/** A request staff write down for a customer who called or came to the office. */
class OpenTicketRequest extends CustomerRequest
{
    public function rules(): array
    {
        return ['customer_id' => ['required', 'integer', 'exists:customers,id'], ...parent::rules()];
    }

    public function messages(): array
    {
        return [
            'customer_id.*' => __('Choose the customer.'),
            'category.required' => __('Choose what it is about.'),
            'body.required' => __('Write what the customer said.'),
        ];
    }
}
