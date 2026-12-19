<?php

namespace App\Http\Requests\Admin;

class InviteStaffRequest extends StaffAccessRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            ...parent::rules(),
        ];
    }
}
