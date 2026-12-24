<?php

namespace App\Http\Requests\Admin;

use App\Enums\AccessLevel;
use App\Enums\Area;
use App\Enums\Scope;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveRoleRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $areas = array_column(Area::cases(), 'value');

        return [
            'name' => ['required', 'string', 'max:60', Rule::unique('roles', 'name')->ignore($this->route('role'))],
            'description' => ['nullable', 'string', 'max:255'],
            'scope' => ['required', Rule::enum(Scope::class)],
            'permissions' => ['required', 'array:'.implode(',', $areas)],
            'permissions.*' => ['required'],
            ...collect(Area::cases())->mapWithKeys(fn (Area $area) => [
                "permissions.{$area->value}" => [Rule::enum(AccessLevel::class)->only($area->levels())],
            ]),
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

            /** @var User $actor */
            $actor = $this->user('web');
            $draft = new Role([
                'permissions' => $this->input('permissions'),
                'scope' => $this->enum('scope', Scope::class),
            ]);

            if ($actor->role === null || ! $draft->isWithin($actor->role)) {
                $validator->errors()->add('permissions', __('A role cannot have more access than your own.'));
            }

            foreach (Area::cases() as $area) {
                $needs = $area->needs();

                if ($needs && $draft->level($area) !== AccessLevel::None && $draft->level($needs) === AccessLevel::None) {
                    $validator->errors()->add("permissions.{$area->value}", __('Give at least View on :area too.', ['area' => $needs->label()]));
                }

                if ($area->isCompanyWide() && $draft->scope !== Scope::All && $this->input("permissions.{$area->value}") === AccessLevel::Manage->value) {
                    $validator->errors()->add("permissions.{$area->value}", __('Only a role for all regions can manage this.'));
                }
            }
        }];
    }
}
