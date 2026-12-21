<?php

namespace App\Http\Requests\Admin;

use App\Models\IpBlock;
use App\Models\Router;
use App\Support\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add an IP block, or edit its price and upstream. The block and its router are
 * fixed once added: customers already hold addresses from it.
 */
class SaveIpBlockRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'upstream' => ['nullable', 'string', 'max:60'],
            'price' => ['required', 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
        ];

        if ($this->route('ipBlock')) {
            return $rules;
        }

        return [
            ...$rules,
            'router_id' => ['required', Rule::in(Router::visibleTo($this->user('web'))->pluck('id'))],
            'cidr' => ['required', 'string', fn (string $attribute, mixed $value, Closure $fail) => $this->checkCidr((string) $value, $fail)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['price.regex' => __('Enter an amount like 500 or 499.50.')];
    }

    /**
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = [
            'upstream' => $this->filled('upstream') ? trim($this->string('upstream')->toString()) : null,
            'price' => Money::toMinor($this->string('price')->toString()),
        ];

        if ($this->route('ipBlock')) {
            return $values;
        }

        [$network, $prefix] = explode('/', trim($this->string('cidr')->toString()));

        return [...$values, 'router_id' => $this->integer('router_id'), 'network' => $network, 'prefix' => (int) $prefix];
    }

    private function checkCidr(string $cidr, Closure $fail): void
    {
        if (! preg_match('#^(\d{1,3}(?:\.\d{1,3}){3})/(\d{1,2})$#', trim($cidr), $parts) || ($start = ip2long($parts[1])) === false) {
            $fail(__('Type the block like 203.0.113.0/27.'));

            return;
        }

        $prefix = (int) $parts[2];

        if ($prefix < 22 || $prefix > 30) {
            $fail(__('Use a block from /22 (1,021 addresses) to /30 (1 address).'));

            return;
        }

        if (! filter_var($parts[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            $fail(__('Static IPs must be public addresses, not private or reserved ones.'));

            return;
        }

        $size = 2 ** (32 - $prefix);

        if ($start % $size !== 0) {
            $fail(__(':ip is not the start of a /:prefix. Did you mean :network/:prefix?', ['ip' => $parts[1], 'prefix' => $prefix, 'network' => long2ip($start - $start % $size)]));

            return;
        }

        $overlap = IpBlock::query()->get()->first(function (IpBlock $block) use ($start, $size) {
            $other = (int) ip2long($block->network);

            return $start < $other + 2 ** (32 - $block->prefix) && $other < $start + $size;
        });

        if ($overlap) {
            $fail(__('This overlaps :cidr, which is already added.', ['cidr' => $overlap->cidr()]));
        }
    }
}
