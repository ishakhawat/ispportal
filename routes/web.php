<?php

use App\Http\Controllers\Pay\PaymentCallbackController;
use App\Http\Controllers\Pay\QuickPayController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Staff sign in at /login; customers sign in at /portal, or pay at /pay without signing in.
Route::get('/', fn (Request $request) => redirect($request->user() ? '/admin' : '/portal'))->name('home');

Route::get('pay', [QuickPayController::class, 'find'])->name('pay.find');
Route::post('pay', [QuickPayController::class, 'lookup'])->name('pay.lookup')->middleware('throttle:pay-lookup');
Route::middleware('signed')->group(function () {
    Route::get('pay/invoices/{invoice}', [QuickPayController::class, 'invoice'])->name('pay.invoice');
    Route::post('pay/invoices/{invoice}/{gateway}', [QuickPayController::class, 'start'])->name('pay.start')->middleware('throttle:120,1,pay-start');
    Route::get('pay/checkouts/{checkout:reference}', [QuickPayController::class, 'result'])->name('pay.result');
});

// Gateways post back without our CSRF token (exempt in bootstrap/app.php); every result is checked with the gateway.
Route::match(['get', 'post'], 'payments/{gateway}/callback', [PaymentCallbackController::class, 'callback'])
    ->name('payments.callback')->whereIn('gateway', ['bkash', 'nagad', 'sslcommerz'])->middleware('throttle:600,1,pay-callback');
Route::post('payments/{gateway}/ipn', [PaymentCallbackController::class, 'ipn'])
    ->name('payments.ipn')->whereIn('gateway', ['bkash', 'nagad', 'sslcommerz'])->middleware('throttle:600,1,pay-ipn');

// A walled-in customer's browser asked for another site and the router sent it here.
Route::fallback(function (Request $request) {
    abort_if($request->getHost() === parse_url((string) config('app.url'), PHP_URL_HOST), 404);

    return redirect()->away(rtrim((string) config('app.url'), '/').'/pay');
});

require __DIR__.'/admin.php';
require __DIR__.'/portal.php';
require __DIR__.'/settings.php';
