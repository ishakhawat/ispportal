<?php

use Illuminate\Support\Facades\Route;

// Staff sign in at /login; the portal has no public pages yet.
Route::redirect('/', '/admin')->name('home');

require __DIR__.'/admin.php';
require __DIR__.'/settings.php';
