<?php

namespace App\Concerns;

use App\Models\Customer;
use App\Models\FiberBox;
use Illuminate\Validation\Rule;

/** Which port of which fiber box a customer's cable is in: both or neither. */
trait FiberPortValidationRules
{
    /** @return array<string, list<mixed>> */
    protected function fiberPortRules(int $popId, int $boxId, ?Customer $customer): array
    {
        $ports = FiberBox::query()->whereKey($boxId)->value('ports') ?? 1;

        return [
            'fiber_box_id' => ['nullable', 'required_with:fiber_port', 'integer', Rule::exists('fiber_boxes', 'id')->where('pop_id', $popId)],
            'fiber_port' => ['nullable', 'required_with:fiber_box_id', 'integer', "between:1,{$ports}",
                Rule::unique('customers')->where('fiber_box_id', $boxId)->ignore($customer)],
            'drop_length' => ['nullable', 'integer', 'between:1,5000'],
        ];
    }

    /** @return array<string, string> */
    protected function fiberPortMessages(): array
    {
        return [
            'fiber_box_id.*' => __('Choose a fiber box of this POP.'),
            'fiber_port.unique' => __('Another customer is on this port. Choose a free one.'),
            'fiber_port.*' => __('Choose a port of this box.'),
            'drop_length.*' => __('Type the cable length in metres, e.g. 45.'),
        ];
    }
}
