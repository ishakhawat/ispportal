<?php

namespace App\Http\Requests\Portal;

use App\Enums\TicketCategory;
use App\Http\Requests\TicketMessageRequest;
use Illuminate\Validation\Rule;

/** A new support request: what it is about, and the first message. */
class OpenTicketRequest extends TicketMessageRequest
{
    public function rules(): array
    {
        return ['category' => ['required', Rule::enum(TicketCategory::class)], ...parent::rules()];
    }

    public function attributes(): array
    {
        return ['category' => __('subject'), ...parent::attributes()];
    }
}
