<?php

namespace App\Http\Requests\Admin;

use App\Enums\UpstreamType;
use App\Models\Router;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Add or edit an upstream link. */
class SaveUpstreamLinkRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $link = $this->route('upstreamLink');

        return [
            'name' => ['required', 'string', 'max:60', Rule::unique('upstream_links')->ignore($link)],
            'type' => ['required', Rule::enum(UpstreamType::class)],
            'provider' => ['nullable', 'string', 'max:60'],
            'router_id' => ['required', Rule::in(Router::visibleTo($this->user('web'))->pluck('id'))],
            'interface' => ['required', 'regex:#^[A-Za-z0-9 ._+/()-]{1,64}$#', Rule::unique('upstream_links')->where('router_id', $this->integer('router_id'))->ignore($link)],
            'capacity_mbps' => ['required', 'integer', 'between:1,1000000'],
            'price' => ['required', 'regex:/^\d{1,6}(\.\d{1,2})?$/'],
            'contract_ends_at' => ['nullable', 'date_format:Y-m-d'],
            'in_use' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'interface.regex' => __('Type the port\'s name as the router shows it, such as sfp-sfpplus1.'),
            'interface.unique' => __('Another link already lands on this port.'),
            'price.regex' => __('Enter an amount like 250 or 249.50.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function values(): array
    {
        return [...$this->validated(), 'in_use' => $this->boolean('in_use'), 'price' => Money::toMinor($this->string('price')->toString())];
    }
}
