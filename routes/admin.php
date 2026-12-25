<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\ApprovalController;
use App\Http\Controllers\Admin\BillingController;
use App\Http\Controllers\Admin\CompanyLogoController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\CustomerImportController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FiberBoxController;
use App\Http\Controllers\Admin\FieldJobController;
use App\Http\Controllers\Admin\HeaderController;
use App\Http\Controllers\Admin\LiveMapController;
use App\Http\Controllers\Admin\PackageController;
use App\Http\Controllers\Admin\PaymentMethodController;
use App\Http\Controllers\Admin\PopController;
use App\Http\Controllers\Admin\RegionController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\RouterController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\StaticIpController;
use App\Http\Controllers\Admin\TicketController;
use App\Http\Controllers\Admin\UpstreamController;
use App\Http\Controllers\Admin\WalletController;
use App\Models\Approval;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'two-factor'])->prefix('admin')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::name('admin.')->group(function () {
        // The header of every page: the bell shows each person only what they may see.
        Route::get('header/attention', [HeaderController::class, 'attention'])->name('header.attention');
        // Tickets are seen by whoever may see customers, as on the tickets page.
        Route::get('header/search', [HeaderController::class, 'search'])->name('header.search')->can('viewAny', Customer::class);

        Route::get('staff', [StaffController::class, 'index'])->name('staff.index')->can('viewAny', User::class);
        Route::post('staff', [StaffController::class, 'store'])->name('staff.store')->can('create', User::class);
        Route::put('staff/{staff}', [StaffController::class, 'update'])->name('staff.update')->can('update', 'staff');
        Route::post('staff/{staff}/invitation', [StaffController::class, 'invite'])->name('staff.invite')->can('update', 'staff')->middleware('throttle:10,1,staff-invite');

        Route::get('roles', [RoleController::class, 'index'])->name('roles.index')->can('viewAny', Role::class);
        Route::get('roles/create', [RoleController::class, 'create'])->name('roles.create')->can('create', Role::class);
        Route::post('roles', [RoleController::class, 'store'])->name('roles.store')->can('create', Role::class);
        Route::get('roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit')->can('update', 'role');
        Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update')->can('update', 'role');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy')->can('delete', 'role');

        Route::get('activity', [ActivityLogController::class, 'index'])->name('activity.index')->can('view-activity');

        Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals')->can('viewAny', Approval::class);
        Route::post('approvals/{approval}/approve', [ApprovalController::class, 'approve'])->name('approvals.approve')->can('approve', 'approval');
        Route::post('approvals/{approval}/decline', [ApprovalController::class, 'decline'])->name('approvals.decline')->can('decline', 'approval');

        Route::get('customers', [CustomerController::class, 'index'])->name('customers.index')->can('viewAny', Customer::class);
        Route::get('customers/create', [CustomerController::class, 'create'])->name('customers.create')->can('create', Customer::class);
        Route::post('customers', [CustomerController::class, 'store'])->name('customers.store')->can('create', Customer::class);
        Route::post('customers/bulk/{action}', [CustomerController::class, 'change'])->name('customers.bulk')->can('create', Customer::class);
        // Before customers/{customer}, which would otherwise take "import" as an id.
        Route::get('customers/import', [CustomerImportController::class, 'show'])->name('customers.import')->can('create', Customer::class);
        Route::get('customers/import/template', [CustomerImportController::class, 'template'])->name('customers.import.template')->can('create', Customer::class);
        Route::post('customers/import', [CustomerImportController::class, 'csv'])->name('customers.import.csv')->can('create', Customer::class);
        Route::post('customers/import/routers/{router}', [CustomerImportController::class, 'router'])->name('customers.import.router')->can('create', Customer::class)->middleware('can:view-network');
        Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('customers.show')->can('view', 'customer');
        Route::get('customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit')->can('update', 'customer');
        Route::put('customers/{customer}', [CustomerController::class, 'update'])->name('customers.update')->can('update', 'customer');
        Route::get('customers/{customer}/documents/{document}', [CustomerController::class, 'document'])->name('customers.documents.show')->can('view', 'customer');
        Route::post('customers/{customer}/kyc-verified', [CustomerController::class, 'verifyKyc'])->name('customers.kyc-verified')->can('update', 'customer');
        Route::post('customers/{customer}/portal', [CustomerController::class, 'openPortal'])->name('customers.portal')->can('openPortal', 'customer');
        Route::post('customers/{customer}/kick', [CustomerController::class, 'kick'])->name('customers.kick')->can('view', 'customer')->middleware('can:manage-suspend');

        // Routers are never deleted from here yet: customers' sessions and the RADIUS log point at them.
        Route::get('network', [RouterController::class, 'index'])->name('network')->can('view-network');
        Route::post('routers', [RouterController::class, 'store'])->name('routers.store')->can('manage-network');
        Route::put('routers/{router}', [RouterController::class, 'update'])->name('routers.update')->can('manage-network');
        Route::post('routers/{router}/setup', [RouterController::class, 'setup'])->name('routers.setup')->can('manage-network');
        Route::post('routers/{router}/check', [RouterController::class, 'check'])->name('routers.check')->can('manage-network');

        Route::get('upstream', [UpstreamController::class, 'index'])->name('upstream')->can('view-upstream');
        Route::post('upstream-links', [UpstreamController::class, 'store'])->name('upstream-links.store')->can('manage-upstream');
        Route::put('upstream-links/{upstreamLink}', [UpstreamController::class, 'update'])->name('upstream-links.update')->can('manage-upstream');

        // Blocks are never deleted: released addresses keep their history in them.
        Route::get('static-ips', [StaticIpController::class, 'index'])->name('static-ips')->can('view-network');
        Route::post('ip-blocks', [StaticIpController::class, 'storeBlock'])->name('ip-blocks.store')->can('manage-network');
        Route::put('ip-blocks/{ipBlock}', [StaticIpController::class, 'updateBlock'])->name('ip-blocks.update')->can('manage-network');
        Route::post('customers/{customer}/static-ip', [StaticIpController::class, 'assign'])->name('customers.static-ip.store')->can('view', 'customer')->middleware('can:manage-network');
        Route::delete('static-ips/{staticIp}', [StaticIpController::class, 'release'])->name('static-ips.destroy')->can('manage-network');

        Route::get('billing', [BillingController::class, 'index'])->name('billing')->can('view-billing');
        Route::get('billing/invoices/{invoice}', [BillingController::class, 'show'])->name('invoices.show')->can('view-billing');
        Route::post('billing/invoices/{invoice}/payments', [BillingController::class, 'pay'])->name('invoices.pay')->can('manage-billing');
        Route::post('billing/checkouts/{checkout}/refund', [BillingController::class, 'refund'])->name('checkouts.refund')->can('manage-refunds');
        Route::post('billing/checkouts/{checkout}/refund-approval', [BillingController::class, 'askRefund'])->name('checkouts.refund-approval')->can('manage-refunds');

        Route::get('wallets', [WalletController::class, 'index'])->name('wallets')->can('view-wallets');
        Route::get('wallets/{reseller}', [WalletController::class, 'show'])->name('wallets.show')->can('view-wallets');
        Route::post('wallets/{reseller}', [WalletController::class, 'store'])->name('wallets.store')->can('manage-wallets');
        Route::post('billing/invoices/{invoice}/wallet', [WalletController::class, 'pay'])->name('invoices.pay-from-wallet')->can('view-wallets');

        Route::get('reports', [ReportController::class, 'index'])->name('reports')->can('view-reports');
        Route::middleware(['can:view-reports', 'can:view-billing'])->group(function () {
            Route::get('reports/{month}/bills.csv', [ReportController::class, 'bills'])->name('reports.bills');
            Route::get('reports/{month}/payments.csv', [ReportController::class, 'payments'])->name('reports.payments');
        });

        // Staff see the tickets of customers in their scope; the controller checks each customer.
        Route::get('tickets', [TicketController::class, 'index'])->name('tickets')->can('viewAny', Customer::class);
        Route::post('tickets', [TicketController::class, 'store'])->name('tickets.store')->can('create', Customer::class);
        Route::post('tickets/{ticket}/messages', [TicketController::class, 'reply'])->name('tickets.reply')->can('viewAny', Customer::class);
        Route::post('tickets/{ticket}/close', [TicketController::class, 'close'])->name('tickets.close')->can('viewAny', Customer::class);

        // The controller checks each job: technicians see their own and the free ones.
        Route::get('jobs', [FieldJobController::class, 'index'])->name('jobs')->can('viewAny', Customer::class);
        Route::get('jobs/{job}', [FieldJobController::class, 'show'])->name('jobs.show')->can('viewAny', Customer::class);
        Route::post('customers/{customer}/jobs', [FieldJobController::class, 'store'])->name('jobs.store')->can('update', 'customer');
        Route::put('jobs/{job}', [FieldJobController::class, 'update'])->name('jobs.update')->can('create', Customer::class);
        Route::post('jobs/{job}/take', [FieldJobController::class, 'take'])->name('jobs.take')->can('viewAny', Customer::class);
        Route::post('jobs/{job}/finish', [FieldJobController::class, 'finish'])->name('jobs.finish')->can('viewAny', Customer::class);
        Route::post('jobs/{job}/cancel', [FieldJobController::class, 'cancel'])->name('jobs.cancel')->can('create', Customer::class);

        // POPs are never deleted: customers and routers point at them.
        Route::get('pops', [PopController::class, 'index'])->name('pops.index')->can('view-network');
        Route::post('pops', [PopController::class, 'store'])->name('pops.store')->can('manage-network');
        Route::put('pops/{pop}', [PopController::class, 'update'])->name('pops.update')->can('manage-network');

        // A box is deleted only while nobody is connected to it.
        Route::get('fiber-boxes', [FiberBoxController::class, 'index'])->name('fiber-boxes.index')->can('view-network');
        Route::post('fiber-boxes', [FiberBoxController::class, 'store'])->name('fiber-boxes.store')->can('manage-network');
        Route::get('fiber-boxes/{fiberBox}', [FiberBoxController::class, 'show'])->name('fiber-boxes.show')->can('view-network');
        Route::put('fiber-boxes/{fiberBox}', [FiberBoxController::class, 'update'])->name('fiber-boxes.update')->can('manage-network');
        Route::delete('fiber-boxes/{fiberBox}', [FiberBoxController::class, 'destroy'])->name('fiber-boxes.destroy')->can('manage-network');
        Route::put('customers/{customer}/fiber-port', [FiberBoxController::class, 'connect'])->name('customers.fiber-port.update')->can('view', 'customer')->middleware('can:manage-network');
        Route::delete('customers/{customer}/fiber-port', [FiberBoxController::class, 'disconnect'])->name('customers.fiber-port.destroy')->can('view', 'customer')->middleware('can:manage-network');

        Route::post('regions', [RegionController::class, 'store'])->name('regions.store')->can('manage-regions');
        Route::put('regions/{region}', [RegionController::class, 'update'])->name('regions.update')->can('manage-regions');

        // Packages are archived, never deleted: there is no destroy route.
        Route::get('packages', [PackageController::class, 'index'])->name('packages.index')->can('view-packages');
        Route::get('packages/create', [PackageController::class, 'create'])->name('packages.create')->can('manage-packages');
        Route::post('packages', [PackageController::class, 'store'])->name('packages.store')->can('manage-packages');
        Route::get('packages/{package}/edit', [PackageController::class, 'edit'])->name('packages.edit')->can('view-packages');
        Route::put('packages/{package}', [PackageController::class, 'update'])->name('packages.update')->can('manage-packages');
        Route::put('packages/{package}/sale', [PackageController::class, 'sale'])->name('packages.sale')->can('manage-packages');
        Route::post('packages/{package}/move', [PackageController::class, 'move'])->name('packages.move')->can('manage-packages')->middleware('can:create,'.Customer::class);

        Route::get('settings/payment-methods', [PaymentMethodController::class, 'index'])->name('settings.payment-methods.index')->can('view-settings');
        Route::put('settings/payment-methods/{gateway}', [PaymentMethodController::class, 'update'])->name('settings.payment-methods.update')->can('manage-settings');
        Route::post('settings/company/logo', [CompanyLogoController::class, 'update'])->name('settings.company.logo.update')->can('manage-settings');
        Route::delete('settings/company/logo', [CompanyLogoController::class, 'destroy'])->name('settings.company.logo.destroy')->can('manage-settings');
        Route::get('settings/{group}', [SettingsController::class, 'edit'])->name('settings.edit')->can('view-settings');
        Route::put('settings/{group}', [SettingsController::class, 'update'])->name('settings.update')->can('manage-settings');

        Route::get('live-map', LiveMapController::class)->name('live-map')->can('view-network');
    });
});
