<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A message on a ticket, from the customer or from staff. */
class TicketMessageRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'max:2000']];
    }

    public function attributes(): array
    {
        return ['body' => __('message')];
    }
}
