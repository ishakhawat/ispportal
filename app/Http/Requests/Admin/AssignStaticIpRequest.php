<?php

namespace App\Http\Requests\Admin;

use App\Models\Customer;
use App\Models\IpBlock;
use App\Support\Money;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Give a customer a static IP from a block on a router at their POP: the next
 * free address, or one typed in.
 */
class AssignStaticIpRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Customer $customer */
        $customer = $this->route('customer');

        return [
            'ip_block_id' => ['required', Rule::in(self::blocksFor($customer)->pluck('id'))],
            'ip' => ['nullable', 'ipv4', function (string $attribute, mixed $value, Closure $fail) {
                $block = IpBlock::query()->find($this->integer('ip_block_id'));

                if ($block && ! $block->canHold((string) $value)) {
                    $fail(__(':ip is not a customer address in :cidr: not the network, gateway (:gateway) or broadcast.', ['ip' => $value, 'cidr' => $block->cidr(), 'gateway' => $block->gateway()]));
                }
            }],
            'price' => ['required', 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ip_block_id.in' => __('Pick a block routed to a router at this customer\'s POP.'),
            'price.regex' => __('Enter an amount like 500 or 499.50.'),
        ];
    }

    /**
     * Blocks a customer can get an address from: on routers at their POP.
     *
     * @return Builder<IpBlock>
     */
    public static function blocksFor(Customer $customer)
    {
        return IpBlock::query()->whereHas('router', fn ($router) => $router->where('pop_id', $customer->pop_id));
    }

    public function block(): IpBlock
    {
        return IpBlock::query()->findOrFail($this->integer('ip_block_id'));
    }

    public function price(): int
    {
        return Money::toMinor($this->string('price')->toString());
    }
}
