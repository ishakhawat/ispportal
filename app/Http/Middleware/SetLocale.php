<?php

namespace App\Http\Middleware;

use App\Enums\SettingGroup;
use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Customer pages are in the language the visitor picked (the "locale" cookie),
 * else the one in Settings › Country & currency. The admin console is English.
 */
class SetLocale
{
    public function __construct(private Settings $settings) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale($request->is('portal', 'portal/*', 'pay', 'pay/*', 'payments/*/callback') ? $this->customerLocale($request) : 'en');

        return $next($request);
    }

    private function customerLocale(Request $request): string
    {
        $picked = $request->cookie('locale');

        return in_array($picked, ['en', 'bn'], true) ? $picked : $this->settings->get(SettingGroup::Region)['locale'];
    }
}
