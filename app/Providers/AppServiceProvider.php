<?php

namespace App\Providers;

use App\Enums\AccessLevel;
use App\Enums\Area;
use App\Enums\Scope;
use App\Models\User;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(Settings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureGates();
        $this->configureTranslations();
        $this->configureRateLimiting();

        // Bulk and bill SMS wait on "low", so sign-in codes and reconnections never stand behind them.
        DevCommands::artisan('queue:listen --queue=default,low --tries=1 --timeout=0', 'queue');
    }

    /** Finding a bill: few tries for one customer ID, many for one address, which customers share (CGNAT). */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('pay-lookup', fn (Request $request) => [
            Limit::perMinute(10)->by('code:'.Str::upper(is_string($code = $request->input('code')) ? trim($code) : '')),
            Limit::perMinute(120)->by('ip:'.$request->ip()),
        ]);
    }

    /**
     * One gate per area and level, e.g. "view-customers" and "manage-refunds".
     */
    protected function configureGates(): void
    {
        foreach (Area::cases() as $area) {
            Gate::define("view-{$area->value}", fn (User $user) => $user->canAccess($area));
            Gate::define("manage-{$area->value}", fn (User $user) => $user->canAccess($area, AccessLevel::Manage));
        }

        // Regions are the whole company's, so regional staff do not change them.
        Gate::define('manage-regions', fn (User $user) => $user->role?->scope === Scope::All && $user->canAccess(Area::Network, AccessLevel::Manage));

        // Resellers see their own wallet; regional cash collectors see none.
        Gate::define('view-wallets', fn (User $user) => in_array($user->role?->scope, [Scope::All, Scope::Own], true) && $user->canAccess(Area::Billing));
        Gate::define('manage-wallets', fn (User $user) => $user->role?->scope === Scope::All && $user->canAccess(Area::Billing, AccessLevel::Manage));
    }

    /**
     * __('English text') finds its translation in lang/{locale}/customer.php.
     * Laravel by itself looks up whole sentences only in JSON files.
     */
    protected function configureTranslations(): void
    {
        Lang::handleMissingKeysUsing(function (string $key, array $replace, string $locale) {
            $words = Lang::get('customer', [], $locale);

            return is_array($words) ? ($words[$key] ?? $key) : $key;
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
