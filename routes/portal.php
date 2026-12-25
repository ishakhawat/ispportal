<?php

use App\Http\Controllers\Portal\HomeController;
use App\Http\Controllers\Portal\LoginController;
use App\Http\Controllers\Portal\NidController;
use App\Http\Controllers\Portal\PackageController;
use App\Http\Controllers\Portal\PasswordController;
use App\Http\Controllers\Portal\RouterLoginController;
use App\Http\Controllers\Portal\SupportController;
use App\Http\Controllers\Portal\UsageController;
use App\Http\Middleware\EndStaffVisit;
use Illuminate\Support\Facades\Route;

// The customer portal: sign in with a password or a code, see and print bills, pay, see usage,
// upgrade, ask for support, set the router login.
// Per-IP limits stay loose because many customers share one public IP (CGNAT);
// the last word of a limit gives it its own counter, or signing in would use up paying.
// OneTimeCode limits codes per phone or email and guesses per code; LoginController limits password guesses.
Route::prefix('portal')->name('portal.')->group(function () {
    Route::middleware('guest:customer')->group(function () {
        Route::get('login', [LoginController::class, 'create'])->name('login');
        Route::post('login', [LoginController::class, 'attempt'])->name('login.attempt')->middleware('throttle:20,1,portal-password');
        Route::get('login/get-code', [LoginController::class, 'ask'])->name('login.ask');
        Route::post('login/get-code', [LoginController::class, 'send'])->name('send')->middleware('throttle:20,1,portal-send');
        Route::get('login/code', [LoginController::class, 'code'])->name('code');
        Route::post('login/code', [LoginController::class, 'verify'])->name('verify')->middleware('throttle:30,1,portal-verify');
        Route::get('login/account', [LoginController::class, 'choices'])->name('choose');
        Route::post('login/account', [LoginController::class, 'choose'])->name('choose.store');
    });

    // auth.session: a changed password signs out every other device.
    // EndStaffVisit: staff may use a customer's portal from the admin console, for a while.
    Route::middleware(['auth:customer', EndStaffVisit::class, 'auth.session'])->group(function () {
        Route::get('/', [HomeController::class, 'show'])->name('home');
        Route::get('bills', [HomeController::class, 'bills'])->name('bills');
        Route::get('bills/{invoice}', [HomeController::class, 'bill'])->name('bills.show');
        Route::get('bills/{invoice}/pay', [HomeController::class, 'pay'])->name('bills.pay');
        // Live speed polls this page every 2 seconds while it is open.
        Route::get('usage', UsageController::class)->name('usage');
        Route::get('packages', [PackageController::class, 'index'])->name('packages');
        Route::post('packages/{package}', [PackageController::class, 'upgrade'])->name('packages.upgrade')->middleware('throttle:20,1,portal-packages-upgrade');
        Route::get('support', [SupportController::class, 'index'])->name('support');
        Route::post('support', [SupportController::class, 'store'])->name('support.store')->middleware('throttle:20,1,portal-support-store');
        Route::get('support/{ticket}', [SupportController::class, 'show'])->name('support.show');
        Route::post('support/{ticket}', [SupportController::class, 'reply'])->name('support.reply')->middleware('throttle:20,1,portal-support-reply');
        Route::get('router', [RouterLoginController::class, 'show'])->name('router');
        Route::post('router/code', [RouterLoginController::class, 'code'])->name('router.code')->middleware('throttle:20,1,portal-router-code');
        Route::put('router', [RouterLoginController::class, 'update'])->name('router.update')->middleware('throttle:30,1,portal-router-update');
        Route::get('nid', [NidController::class, 'show'])->name('nid');
        Route::post('nid', [NidController::class, 'store'])->name('nid.store')->middleware('throttle:10,1,portal-nid-store');
        Route::get('password', [PasswordController::class, 'show'])->name('password');
        Route::post('password/code', [PasswordController::class, 'code'])->name('password.code')->middleware('throttle:20,1,portal-password-code');
        Route::put('password', [PasswordController::class, 'update'])->name('password.update')->middleware('throttle:30,1,portal-password-update');
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
    });
});
