<?php

namespace App\Http\Requests\Admin;

use App\Concerns\FiberPortValidationRules;
use App\Concerns\LocationValidationRules;
use App\Enums\AccessLevel;
use App\Enums\Area;
use App\Enums\ConnectionType;
use App\Enums\CustomerStatus;
use App\Enums\KycDocument;
use App\Models\Customer;
use App\Models\Package;
use App\Models\Pop;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Validator;

/**
 * Add or edit a customer. For PPPoE, a blank username or password keeps the saved
 * one, or SaveCustomer makes one up. DHCP customers need their router's MAC.
 * A blank NID keeps the saved NID.
 */
class SaveCustomerRequest extends FormRequest
{
    use FiberPortValidationRules, LocationValidationRules;

    /** MikroTik and RADIUS take printable ASCII without spaces. */
    /** Printable ASCII without spaces: RouterOS and RADIUS take it as it is. */
    public const PASSWORD = 'regex:/^[\x21-\x7E]+$/';

    public const USERNAME = 'regex:/^[a-z0-9][a-z0-9._-]{2,31}$/';

    protected function prepareForValidation(): void
    {
        $this->merge([
            // One format, so search and SMS always work.
            'phone' => Customer::localPhone((string) preg_replace('/(?!^\+)\D/', '', trim((string) $this->input('phone')))),
            'email' => strtolower(trim((string) $this->input('email'))) ?: null,
            'pppoe_username' => strtolower(trim((string) $this->input('pppoe_username'))),
            'nid' => preg_replace('/\s/', '', (string) $this->input('nid')),
            'mac_address' => self::normalizeMac((string) $this->input('mac_address')),
        ]);
    }

    /**
     * Routers print MACs as aa-bb-cc…, AABB.CCDD… or aa:bb:cc…; store one form.
     * Anything that is not 12 hex digits is kept as typed, so validation says why.
     */
    public static function normalizeMac(string $typed): ?string
    {
        $typed = trim($typed);
        $hex = strtoupper((string) preg_replace('/[^0-9a-fA-F]/', '', $typed));

        return match (true) {
            $typed === '' => null,
            strlen($hex) === 12 => implode(':', str_split($hex, 2)),
            default => $typed,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $customer = $this->customer();
        $image = ['nullable', File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(5 * 1024)];

        return [
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'regex:/^\+?\d{7,15}$/'],
            // Customers sign in with it. ASCII only: MySQL finds joé@… when asked for joe@….
            'email' => ['nullable', 'string', 'ascii', 'email', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            ...$this->locationRules(),
            'pop_id' => ['required', 'integer', Rule::in(Pop::visibleTo($this->actor())->pluck('id'))],
            ...$this->fiberPortRules($this->integer('pop_id'), $this->integer('fiber_box_id'), $customer),
            'package_id' => ['required', 'integer', 'exists:packages,id'],
            // New customers start waiting for installation or already active.
            'status' => ['required', Rule::enum(CustomerStatus::class)
                ->only($customer ? CustomerStatus::cases() : [CustomerStatus::Pending, CustomerStatus::Active])],
            'connection_type' => ['required', Rule::enum(ConnectionType::class)],
            'pppoe_username' => ['nullable', self::USERNAME, Rule::unique('customers')->ignore($customer)],
            'pppoe_password' => ['nullable', 'string', 'min:6', 'max:32', self::PASSWORD],
            'mac_address' => ['nullable', 'required_if:connection_type,'.ConnectionType::Dhcp->value,
                'regex:/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/', Rule::unique('customers')->ignore($customer)],
            'nid' => ['nullable', 'regex:/^(\d{10}|\d{13}|\d{17})$/'],
            KycDocument::NidFront->value => $image,
            KycDocument::NidBack->value => $image,
            KycDocument::Photo->value => $image,
            'reason' => ['nullable', 'string', 'max:255'],
            // Only when adding: a customer moved from another system who already paid. Later it changes only by payment.
            // Billing staff only: it is time without a bill, which a reseller could give away.
            'paid_until' => $customer || ! self::maySetPaidUntil($this->actor()) ? ['prohibited'] : ['nullable', 'date_format:Y-m-d', 'after:-1 year', 'before:+1 year'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => __('Type the phone number with digits only, e.g. 01711000000.'),
            ...$this->locationMessages(),
            ...$this->fiberPortMessages(),
            'pop_id.in' => __('Choose a POP in your area.'),
            'pppoe_username.regex' => __('Use 3–32 lowercase letters, digits, dots, dashes or underscores, starting with a letter or digit.'),
            'pppoe_username.unique' => __('Another customer already has this username.'),
            'pppoe_password.regex' => __('Use letters, digits and symbols without spaces.'),
            'nid.regex' => __('An NID number has 10, 13 or 17 digits.'),
            'mac_address.required_if' => __('Type the MAC address of the customer\'s router.'),
            'mac_address.regex' => __('A MAC address has 12 letters and digits, e.g. 3C:84:6A:12:AB:7F.'),
            'mac_address.unique' => __('Another customer already has this MAC address.'),
            'paid_until.prohibited' => $this->customer()
                ? __('Paid until changes only by a payment.')
                : __('Only staff who manage billing can set paid until.'),
            'paid_until.date_format' => __('Write the date as year-month-day, e.g. 2027-01-31.'),
        ];
    }

    /**
     * Field names in messages, also for imported rows.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'pop_id' => __('POP'),
            'package_id' => __('package'),
            'pppoe_username' => __('router username'),
            'pppoe_password' => __('router password'),
            'mac_address' => __('MAC address'),
            'nid' => __('NID number'),
            'paid_until' => __('paid until'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $customer = $this->customer();
            $package = Package::findOrFail($this->integer('package_id'));
            $pop = Pop::with('region')->findOrFail($this->integer('pop_id'));

            if ($package->id !== $customer?->package_id && ! $package->isOfferedIn($pop->region_id)) {
                $validator->errors()->add('package_id', __('This package is not offered in :region.', ['region' => $pop->region->name]));
            }

            if ($customer && $package->price < $customer->package->price && ! $this->filled('reason')) {
                $validator->errors()->add('reason', __('Say why this customer moves to a cheaper package.'));
            }

            $status = $this->enum('status', CustomerStatus::class);
            $suspending = $status !== $customer?->status
                && in_array(CustomerStatus::Suspended, [$status, $customer?->status], true);

            if ($suspending && ! $this->actor()->canAccess(Area::SuspendKick, AccessLevel::Manage)) {
                $validator->errors()->add('status', __('Your role cannot suspend or restore customers.'));
            }
        }];
    }

    /**
     * Column values to save. Blank login fields and NID are left out, so they stay
     * as saved; a login the connection type does not use is cleared.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $type = $this->enum('connection_type', ConnectionType::class);

        return collect($this->safe()->only(['name', 'phone', 'email', 'address', 'latitude', 'longitude', 'pop_id', 'fiber_box_id', 'fiber_port', 'drop_length', 'package_id', 'status', 'connection_type', 'pppoe_username', 'pppoe_password', 'mac_address', 'nid']))
            ->reject(fn ($value, string $key) => in_array($key, ['pppoe_username', 'pppoe_password', 'nid'], true) && blank($value))
            ->merge($type === ConnectionType::Pppoe ? [] : ['pppoe_username' => null, 'pppoe_password' => null])
            ->merge($type === ConnectionType::Dhcp ? [] : ['mac_address' => null])
            ->merge($this->filled('paid_until') ? ['expires_at' => $this->input('paid_until')] : [])
            ->all();
    }

    /**
     * Newly uploaded KYC images.
     *
     * @return array<string, UploadedFile>
     */
    public function documents(): array
    {
        return collect(KycDocument::cases())
            ->filter(fn (KycDocument $document) => $this->hasFile($document->value))
            ->mapWithKeys(fn (KycDocument $document) => [$document->value => $this->file($document->value)])
            ->all();
    }

    public static function maySetPaidUntil(User $actor): bool
    {
        return $actor->canAccess(Area::Billing, AccessLevel::Manage);
    }

    private function customer(): ?Customer
    {
        $customer = $this->route('customer');

        return $customer instanceof Customer ? $customer : null;
    }

    private function actor(): User
    {
        /** @var User */
        return $this->user('web');
    }
}
