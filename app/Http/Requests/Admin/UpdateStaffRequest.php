<?php

namespace App\Http\Requests\Admin;

class UpdateStaffRequest extends StaffAccessRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'is_active' => ['required', 'boolean'],
        ];
    }
}
