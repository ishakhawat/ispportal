<?php

namespace App\Http\Requests\Admin;

use App\Concerns\LocationValidationRules;
use App\Models\FiberBox;
use App\Models\Pop;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add or edit a fiber box. With customers on it, it stays at its POP and keeps the ports they use.
 */
class SaveFiberBoxRequest extends FormRequest
{
    use LocationValidationRules;

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $box = $this->route('fiberBox');
        $box = $box instanceof FiberBox ? $box : null;
        $highest = (int) $box?->customers()->max('fiber_port');
        $pops = $box && $highest ? [$box->pop_id] : Pop::visibleTo($this->user('web'))->pluck('id');

        return [
            'pop_id' => ['required', 'integer', Rule::in($pops)],
            'code' => ['required', 'max:20', 'regex:/^[A-Z0-9]+(-[A-Z0-9]+)*$/', Rule::unique('fiber_boxes')->ignore($box)],
            'ports' => ['required', 'integer', Rule::in(array_filter(FiberBox::SIZES, fn (int $size) => $size >= $highest))],
            'place' => ['nullable', 'string', 'max:120'],
            ...$this->locationRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pop_id.in' => $this->route('fiberBox')
                ? __('Free its ports before moving this box to another POP.')
                : __('Choose a POP in your area.'),
            'code.regex' => __('Use letters, digits and dashes, e.g. MRP-B4.'),
            'code.unique' => __('Another box already has this code.'),
            'ports.in' => $this->route('fiberBox')
                ? __('A customer is on a higher port. Move them first.')
                : __('Choose how many ports the box has.'),
            ...$this->locationMessages(),
        ];
    }
}
