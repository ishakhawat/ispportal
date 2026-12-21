<?php

use App\Http\Controllers\Portal\HomeController;
use App\Http\Controllers\Portal\LoginController;
use App\Http\Controllers\Portal\PackageController;
use App\Http\Controllers\Portal\RouterLoginController;
use App\Http\Controllers\Portal\UsageController;
use Illuminate\Support\Facades\Route;

// The customer portal: sign in with an SMS code, see bills, pay, see usage, upgrade, set the router login.
// Per-IP limits stay loose because many customers share one public IP (CGNAT);
// SmsCode limits codes per phone and guesses per code.
Route::prefix('my')->name('portal.')->group(function () {
    Route::middleware('guest:customer')->group(function () {
        Route::get('login', [LoginController::class, 'create'])->name('login');
        Route::post('login', [LoginController::class, 'send'])->name('send')->middleware('throttle:20,1');
        Route::get('login/code', [LoginController::class, 'code'])->name('code');
        Route::post('login/code', [LoginController::class, 'verify'])->name('verify')->middleware('throttle:30,1');
        Route::get('login/account', [LoginController::class, 'choices'])->name('choose');
        Route::post('login/account', [LoginController::class, 'choose'])->name('choose.store');
    });

    Route::middleware('auth:customer')->group(function () {
        Route::get('/', [HomeController::class, 'show'])->name('home');
        Route::get('bills', [HomeController::class, 'bills'])->name('bills');
        Route::get('bills/{invoice}/pay', [HomeController::class, 'pay'])->name('bills.pay');
        // Live speed polls this page every 2 seconds while it is open.
        Route::get('usage', UsageController::class)->name('usage');
        Route::get('packages', [PackageController::class, 'index'])->name('packages');
        Route::post('packages/{package}', [PackageController::class, 'upgrade'])->name('packages.upgrade')->middleware('throttle:20,1');
        Route::get('router', [RouterLoginController::class, 'show'])->name('router');
        Route::post('router/code', [RouterLoginController::class, 'code'])->name('router.code')->middleware('throttle:20,1');
        Route::put('router', [RouterLoginController::class, 'update'])->name('router.update')->middleware('throttle:30,1');
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
    });
});
