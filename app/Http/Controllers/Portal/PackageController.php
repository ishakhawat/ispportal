<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Billing\AddProratedCharge;
use App\Actions\Packages\UpgradePackage;
use App\Enums\CustomerStatus;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Package;
use App\Support\BillingCalendar;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The signed-in customer's package and the dearer ones they may move to. Prices include VAT. */
class PackageController extends Controller
{
    public function __construct(private BillingCalendar $calendar, private Settings $settings, private AddProratedCharge $charge) {}

    public function index(#[CurrentUser('customer')] Customer $customer): Response
    {
        $current = $customer->package;

        return Inertia::render('portal/Packages', [
            'current' => $this->card($current),
            'active' => $customer->status === CustomerStatus::Active,
            'upgrades' => Package::query()->upgradesFor($customer)->orderBy('price')->get()->map(function (Package $package) use ($customer, $current) {
                $extra = $this->charge->upgradePreview($customer, $current, $package);

                return [...$this->card($package), 'extra' => $extra ? $this->price($extra) : null];
            }),
        ]);
    }

    public function upgrade(#[CurrentUser('customer')] Customer $customer, Package $package, UpgradePackage $upgrade): RedirectResponse
    {
        $upgrade->handle($customer, $package);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('You are on :package now. The new speed starts within a minute.', ['package' => $package->name])]);

        return to_route('portal.packages');
    }

    /**
     * @return array{id: int, name: string, download: string, upload: string, price: string, fair_use_gb: int|null}
     */
    private function card(Package $package): array
    {
        return [
            'id' => $package->id,
            'name' => $package->name,
            'download' => Package::mbps($package->download_kbps),
            'upload' => Package::mbps($package->upload_kbps),
            'price' => $this->price($package->price),
            'fair_use_gb' => $package->fair_use_gb,
        ];
    }

    private function price(int $amount): string
    {
        return Money::format($this->calendar->vat($amount)[1], $this->settings->currency());
    }
}
