<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('admin')->group(function () {
    Route::inertia('/', 'admin/Planned', ['slice' => 'Slice 4'])->name('dashboard');

    // shortcut: screens not built yet show a "planned" page; each slice in
    // docs/WORKFLOW.md replaces its line here with the real controller.
    $planned = [
        'live-map' => 'Stage 2',
        'customers' => 'Slice 4',
        'packages' => 'Slice 3',
        'network' => 'Slice 5',
        'static-ips' => 'Slice 4',
        'upstream' => 'Slice 5',
        'billing' => 'Slice 7',
        'tickets' => 'Slice 9',
        'reports' => 'Slice 10',
        'staff' => 'Slice 1',
        'roles' => 'Slice 1',
        'settings/company' => 'Slice 2',
        'settings/region' => 'Slice 2',
        'settings/payment-methods' => 'Slice 2',
        'settings/billing-rules' => 'Slice 2',
        'settings/tax' => 'Slice 2',
        'settings/sms' => 'Slice 2',
    ];

    foreach ($planned as $path => $slice) {
        Route::inertia($path, 'admin/Planned', ['slice' => $slice])
            ->name('admin.'.str_replace('/', '.', $path));
    }
});
