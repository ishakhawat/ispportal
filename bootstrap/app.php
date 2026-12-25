<?php

use App\Http\Middleware\EndStaffVisit;
use App\Http\Middleware\EnsureTwoFactorEnabled;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetLocale;
use Illuminate\Contracts\Session\Middleware\AuthenticatesSessions;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'locale', 'sidebar_state']);

        $middleware->alias(['two-factor' => EnsureTwoFactorEnabled::class]);

        // Laravel sorts by this list: without it auth.session runs first and signs visiting staff out.
        $middleware->prependToPriorityList(before: AuthenticatesSessions::class, prepend: EndStaffVisit::class);

        // The customer portal (/portal) has its own sign-in page and home.
        $middleware->redirectGuestsTo(fn (Request $request) => route($request->is('portal', 'portal/*') ? 'portal.login' : 'login'));
        $middleware->redirectUsersTo(fn (Request $request) => route($request->is('portal', 'portal/*') ? 'portal.home' : 'dashboard'));

        // Payment gateways post results from their own sites; CompleteCheckout verifies each with the gateway.
        $middleware->validateCsrfTokens(except: ['payments/*']);

        $middleware->web(append: [
            EnsureUserIsActive::class,
            SetLocale::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // The mail server is down or its settings are wrong. Still logged; the visitor gets a message, not an error page.
        $exceptions->render(fn (TransportExceptionInterface $e, Request $request) => $request->expectsJson()
            ? null
            : back()->withErrors(['email' => __('We could not send the email right now. Please try again later.')]));
    })->create();
