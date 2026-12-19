<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\StaffController;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'two-factor'])->prefix('admin')->group(function () {
    Route::inertia('/', 'admin/Planned', ['slice' => 'Slice 4'])->name('dashboard');

    Route::name('admin.')->group(function () {
        Route::get('staff', [StaffController::class, 'index'])->name('staff.index')->can('viewAny', User::class);
        Route::post('staff', [StaffController::class, 'store'])->name('staff.store')->can('create', User::class);
        Route::put('staff/{staff}', [StaffController::class, 'update'])->name('staff.update')->can('update', 'staff');

        Route::get('roles', [RoleController::class, 'index'])->name('roles.index')->can('viewAny', Role::class);
        Route::get('roles/create', [RoleController::class, 'create'])->name('roles.create')->can('create', Role::class);
        Route::post('roles', [RoleController::class, 'store'])->name('roles.store')->can('create', Role::class);
        Route::get('roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit')->can('update', 'role');
        Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update')->can('update', 'role');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy')->can('delete', 'role');

        Route::get('activity', [ActivityLogController::class, 'index'])->name('activity.index')->can('view-activity');

        // shortcut: screens not built yet show a "planned" page; each slice in
        // docs/WORKFLOW.md replaces its line here with the real controller.
        $planned = [
            'live-map' => ['Stage 2', 'network'],
            'customers' => ['Slice 4', 'customers'],
            'packages' => ['Slice 3', 'packages'],
            'network' => ['Slice 5', 'network'],
            'static-ips' => ['Slice 4', 'network'],
            'upstream' => ['Slice 5', 'upstream'],
            'billing' => ['Slice 7', 'billing'],
            'tickets' => ['Slice 9', 'customers'],
            'reports' => ['Slice 10', 'reports'],
            'settings/company' => ['Slice 2', 'settings'],
            'settings/region' => ['Slice 2', 'settings'],
            'settings/payment-methods' => ['Slice 2', 'settings'],
            'settings/billing-rules' => ['Slice 2', 'settings'],
            'settings/tax' => ['Slice 2', 'settings'],
            'settings/sms' => ['Slice 2', 'settings'],
        ];

        foreach ($planned as $path => [$slice, $area]) {
            Route::inertia($path, 'admin/Planned', ['slice' => $slice])
                ->name(str_replace('/', '.', $path))
                ->can("view-{$area}");
        }
    });
});
