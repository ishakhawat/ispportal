<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\PackageController;
use App\Http\Controllers\Admin\PaymentMethodController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingsController;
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

        // Packages are archived, never deleted: there is no destroy route.
        Route::get('packages', [PackageController::class, 'index'])->name('packages.index')->can('view-packages');
        Route::get('packages/create', [PackageController::class, 'create'])->name('packages.create')->can('manage-packages');
        Route::post('packages', [PackageController::class, 'store'])->name('packages.store')->can('manage-packages');
        Route::get('packages/{package}/edit', [PackageController::class, 'edit'])->name('packages.edit')->can('view-packages');
        Route::put('packages/{package}', [PackageController::class, 'update'])->name('packages.update')->can('manage-packages');

        Route::get('settings/payment-methods', [PaymentMethodController::class, 'index'])->name('settings.payment-methods.index')->can('view-settings');
        Route::put('settings/payment-methods/{gateway}', [PaymentMethodController::class, 'update'])->name('settings.payment-methods.update')->can('manage-settings');
        Route::get('settings/{group}', [SettingsController::class, 'edit'])->name('settings.edit')->can('view-settings');
        Route::put('settings/{group}', [SettingsController::class, 'update'])->name('settings.update')->can('manage-settings');

        // shortcut: screens not built yet show a "planned" page; each slice in
        // docs/WORKFLOW.md replaces its line here with the real controller.
        $planned = [
            'live-map' => ['Stage 2', 'network'],
            'customers' => ['Slice 4', 'customers'],
            'network' => ['Slice 5', 'network'],
            'static-ips' => ['Slice 4', 'network'],
            'upstream' => ['Slice 5', 'upstream'],
            'billing' => ['Slice 7', 'billing'],
            'tickets' => ['Slice 9', 'customers'],
            'reports' => ['Slice 10', 'reports'],
        ];

        foreach ($planned as $path => [$slice, $area]) {
            Route::inertia($path, 'admin/Planned', ['slice' => $slice])
                ->name($path)
                ->can("view-{$area}");
        }
    });
});
