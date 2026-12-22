<?php

namespace App\Actions\Billing;

use App\Enums\LineKind;
use App\Enums\SettingGroup;
use App\Models\Customer;
use App\Models\InvoiceLine;
use App\Models\Package;
use App\Support\BillingCalendar;
use App\Support\Settings;

/**
 * A change in the middle of time already billed (a static IP added or released,
 * an upgrade) is charged or credited for the days left, on the next bill.
 */
class AddProratedCharge
{
    public function __construct(private BillingCalendar $calendar, private Settings $settings) {}

    /**
     * @param  int  $monthly  paisa a month; negative for a credit
     */
    public function handle(Customer $customer, LineKind $kind, string $description, int $monthly): ?InvoiceLine
    {
        $amount = $this->amount($customer, $monthly);
        $until = $this->calendar->billedUntil($customer);

        if ($amount === null || $until === null) {
            return null;
        }

        return InvoiceLine::query()->create([
            'customer_id' => $customer->id,
            'kind' => $kind,
            'description' => $description.' · '.$this->calendar->describeForBill($this->calendar->today(), $until),
            'amount' => $amount,
        ]);
    }

    /**
     * A dearer package from mid-period costs the difference for the days already
     * billed. A cheaper one gives no credit: it was paid for at the old price.
     */
    public function upgrade(Customer $customer, Package $old, Package $new): ?InvoiceLine
    {
        return $this->upgradeCost($old, $new) > 0
            ? $this->handle($customer, LineKind::Upgrade, "Upgrade {$old->name} → {$new->name}", $this->upgradeCost($old, $new))
            : null;
    }

    /** What upgrade() would add to the next bill, in paisa, or null for nothing. */
    public function upgradePreview(Customer $customer, Package $old, Package $new): ?int
    {
        return $this->upgradeCost($old, $new) > 0 ? $this->amount($customer, $this->upgradeCost($old, $new)) : null;
    }

    /** The monthly difference charged for an upgrade; 0 when prorating is switched off. */
    private function upgradeCost(Package $old, Package $new): int
    {
        return $this->settings->get(SettingGroup::Billing)['prorate_upgrades'] ? max(0, $new->price - $old->price) : 0;
    }

    /** $monthly for the days already billed, or null when nothing is billed ahead. */
    private function amount(Customer $customer, int $monthly): ?int
    {
        $until = $this->calendar->billedUntil($customer);

        if ($until === null || $monthly === 0) {
            return null;
        }

        return $this->calendar->prorate(abs($monthly), $this->calendar->today(), $until) * ($monthly < 0 ? -1 : 1);
    }
}
