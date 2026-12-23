<?php

namespace App\Http\Requests\Admin;

use App\Models\Pop;
use App\Models\Region;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add or rename a POP. Regional staff only work inside their own region.
 */
class SavePopRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $place = preg_match('/^\s*(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)\s*$/', (string) $this->input('location'), $parts);

        $this->merge([
            'code' => strtoupper(trim((string) $this->input('code'))),
            // Left as typed when it cannot be read, so the rule below refuses it.
            'latitude' => $place ? $parts[1] : $this->input('location'),
            'longitude' => $place ? $parts[2] : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $pop = $this->route('pop');
        $pop = $pop instanceof Pop ? $pop : null;

        return [
            'region_id' => ['required', 'integer', Rule::in(Region::visibleTo($this->actor())->pluck('id'))],
            'name' => ['required', 'string', 'max:60',
                Rule::unique('pops')->where('region_id', $this->integer('region_id'))->ignore($pop)],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'code' => ['required', 'regex:/^[A-Z]{2,6}$/', Rule::unique('pops')->ignore($pop)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'region_id.in' => __('Choose a region you work in.'),
            'name.unique' => __('This region already has a POP with this name.'),
            'latitude.*' => $location = __('Paste it as latitude, longitude, like 23.8042, 90.3667.'),
            'longitude.*' => $location,
            'code.regex' => __('Use 2–6 letters, e.g. MRP.'),
            'code.unique' => __('Another POP already uses this code.'),
        ];
    }

    private function actor(): User
    {
        /** @var User */
        return $this->user('web');
    }
}
