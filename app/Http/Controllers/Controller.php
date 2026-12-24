<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;

abstract class Controller
{
    /** The signed-in staff member. */
    protected function actor(Request $request): User
    {
        /** @var User */
        return $request->user('web');
    }
}
