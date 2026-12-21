<?php

namespace App\Actions\Customers;

use App\Actions\Billing\AddProratedCharge;
use App\Actions\Radius\SyncRadiusLogin;
use App\Enums\AuditAction;
use App\Enums\ConnectionType;
use App\Enums\KycDocument;
use App\Enums\LineKind;
use App\Enums\Scope;
use App\Enums\SettingGroup;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Package;
use App\Models\Pop;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class SaveCustomer
{
    public function __construct(
        private StoreKycDocument $documents,
        private SyncRadiusLogin $radius,
        private AddProratedCharge $charge,
        private Settings $settings,
    ) {}

    /**
     * Creates a customer, or updates $customer when given, and logs the change.
     * A PPPoE customer without a username or password gets one made up. Returns
     * the router password when it is new (made up or typed), so staff can pass
     * it on once; it is never shown again.
     *
     * @param  array<string, mixed>  $values  from SaveCustomerRequest::values()
     * @param  array<string, UploadedFile>  $uploads  from SaveCustomerRequest::documents()
     * @return array{0: Customer, 1: string|null}
     */
    public function handle(array $values, array $uploads, ?string $reason, User $actor, ?Customer $customer = null): array
    {
        $needsPassword = ($values['connection_type'] ?? null) === ConnectionType::Pppoe->value
            && blank($values['pppoe_password'] ?? null)
            && blank($customer?->pppoe_password);

        if ($needsPassword) {
            $values['pppoe_password'] = Str::password(10, symbols: false);
        }

        $stored = [];

        try {
            foreach ($uploads as $column => $file) {
                $stored[$column] = $this->documents->handle($file, KycDocument::from($column));
            }

            [$customer, $replaced] = DB::transaction(fn () => $this->save($customer ?? new Customer, $values, $stored, $reason, $actor));
        } catch (Throwable $e) {
            // Nothing was saved, so the new files point nowhere.
            array_map($this->documents->delete(...), $stored);

            throw $e;
        }

        array_map($this->documents->delete(...), $replaced);

        return [$customer, $values['pppoe_password'] ?? null];
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, string>  $stored  column => new file path
     * @return array{0: Customer, 1: list<string>} the customer and the file paths it no longer uses
     */
    private function save(Customer $customer, array $values, array $stored, ?string $reason, User $actor): array
    {
        $creating = ! $customer->exists;
        $before = $creating ? null : $this->snapshot($customer);
        $replaced = array_values(array_filter(array_map(fn (string $column) => $customer->getAttribute($column), array_keys($stored))));

        $pop = Pop::query()->whereKey($values['pop_id'])->firstOrFail();
        $customer->fill($values)->forceFill([...$stored, 'region_id' => $pop->region_id]);

        if ($creating && $actor->role?->scope === Scope::Own) {
            $customer->reseller_id = $actor->id;
        }

        $secrets = array_keys(array_filter([
            'router_password' => $customer->isDirty('pppoe_password'),
            'nid' => $customer->isDirty('nid'),
            'kyc_documents' => $stored !== [],
        ]));

        // A new NID or ID image has not been checked yet.
        if ($customer->isDirty('nid') || $stored !== []) {
            $customer->forceFill(['kyc_verified_at' => null, 'kyc_verified_by' => null]);
        }

        $oldPackageId = $customer->getOriginal('package_id');
        $customer->save();

        if (! $creating && $customer->wasChanged('package_id')) {
            $this->chargeUpgrade($customer, Package::query()->whereKey($oldPackageId)->firstOrFail());
        }

        if ($creating) {
            $customer->forceFill(['code' => $pop->code.'-'.(10000 + $customer->id)])->save();
        }

        if ($customer->connection_type === ConnectionType::Pppoe && blank($customer->pppoe_username)) {
            $customer->forceFill(['pppoe_username' => $this->usernameFrom((string) $customer->code)])->save();
        }

        // Same transaction: the router login never disagrees with the customer row.
        $this->radius->handle($customer);

        AuditLog::record(
            $creating ? AuditAction::CustomerCreated : AuditAction::CustomerUpdated,
            $customer,
            $before,
            [
                ...$this->snapshot($customer->refresh()),
                ...array_fill_keys($secrets, __('(changed)')),
                ...($reason ? ['reason' => $reason] : []),
            ],
        );

        return [$customer, $replaced];
    }

    /**
     * A dearer package from mid-period costs the difference for the days already
     * billed. A cheaper one gives no credit: it was paid for at the old price.
     */
    private function chargeUpgrade(Customer $customer, Package $old): void
    {
        $new = $customer->package()->firstOrFail();

        if ($new->price > $old->price && $this->settings->get(SettingGroup::Billing)['prorate_upgrades']) {
            $this->charge->handle($customer, LineKind::Upgrade, "Upgrade {$old->name} → {$new->name}", $new->price - $old->price);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Customer $customer): array
    {
        return [
            'name' => $customer->name,
            'phone' => $customer->phone,
            'address' => $customer->address,
            'pop' => $customer->pop->name,
            'package' => $customer->package->name,
            'status' => $customer->status->value,
            'connection_type' => $customer->connection_type->value,
            'pppoe_username' => $customer->pppoe_username,
            'mac_address' => $customer->mac_address,
        ];
    }

    /**
     * The customer ID without the dash (MRP-10234 → mrp10234). If staff already
     * gave that name to someone else, a number is added (mrp10234-2).
     */
    private function usernameFrom(string $code): string
    {
        $base = strtolower(str_replace('-', '', $code));
        $username = $base;

        for ($n = 2; Customer::where('pppoe_username', $username)->exists(); $n++) {
            $username = "{$base}-{$n}";
        }

        return $username;
    }
}
