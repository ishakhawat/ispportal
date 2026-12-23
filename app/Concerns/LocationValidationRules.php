<?php

namespace App\Concerns;

/** A place for the live map: both numbers or neither. */
trait LocationValidationRules
{
    /** @return array<string, list<string>> */
    protected function locationRules(): array
    {
        return [
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
        ];
    }

    /** @return array<string, string> */
    protected function locationMessages(): array
    {
        return [
            'latitude.*' => __('Type a latitude like 23.8042.'),
            'longitude.*' => __('Type a longitude like 90.3667.'),
        ];
    }
}
