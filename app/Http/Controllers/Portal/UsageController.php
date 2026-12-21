<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Network\ReadLiveSpeed;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\UsageHistory;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;

/** The signed-in customer's data use, and their speed right now while the page is open. */
class UsageController extends Controller
{
    public function __invoke(#[CurrentUser('customer')] Customer $customer, UsageHistory $usage, ReadLiveSpeed $live): Response
    {
        return Inertia::render('portal/Usage', [
            'periods' => fn () => $usage->periods($customer),
            'usedThisMonth' => fn () => $usage->thisMonth($customer),
            'fairUseGb' => fn () => $customer->package->fair_use_gb,
            // Asked for by the page once it is open, so a slow router never delays it.
            'live' => Inertia::optional(fn () => $live->handle($customer)),
        ]);
    }
}
