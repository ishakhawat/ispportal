<?php

namespace App\Http\Requests\Admin;

use App\Enums\ConnectionType;
use App\Enums\CustomerStatus;
use App\Models\Router;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Customers from a router's own PPP logins: each PPP profile is matched to a
 * package. Names and phone numbers come from each login's comment.
 */
class ImportRouterRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'packages' => ['required', 'array'],
            'packages.*' => ['required', 'integer', 'exists:packages,id'],
            'check_only' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['packages.*.required' => __('Choose a package for every PPP profile.')];
    }

    /**
     * Customer form fields per login, numbered from 1 in the router's order.
     *
     * @param  list<array{name: string, password: string, profile: string, comment: string, disabled: bool}>  $secrets
     * @return array<int, array<string, mixed>>
     */
    public function rows(Router $router, array $secrets): array
    {
        /** @var array<string, int|string> $packages */
        $packages = $this->input('packages', []);
        $rows = [];

        foreach ($secrets as $i => $secret) {
            // Comments often read "Rahim Uddin 01711000000": the number becomes the phone.
            preg_match('/(?:\+?88)?01[3-9]\d{8}/', $secret['comment'], $phone);
            $name = trim((string) preg_replace('/\s+/', ' ', str_replace($phone[0] ?? "\0", '', $secret['comment'])), " \t-,|");

            $rows[$i + 1] = [
                'name' => $name !== '' ? $name : $secret['name'],
                'phone' => $phone[0] ?? '',
                'address' => __('Not recorded: imported from :router', ['router' => $router->name]),
                'pop_id' => $router->pop_id,
                'package_id' => (int) ($packages[$secret['profile']] ?? 0),
                // A disabled login waits for staff to activate it.
                'status' => ($secret['disabled'] ? CustomerStatus::Pending : CustomerStatus::Active)->value,
                'connection_type' => ConnectionType::Pppoe->value,
                'pppoe_username' => $secret['name'],
                'pppoe_password' => $secret['password'],
                // A made-up password would lock the customer out: their router keeps the old one.
                ...($secret['password'] === '' ? ['_error' => __('The router did not show this password. Add the sensitive policy to the portal\'s user group on the router.')] : []),
            ];
        }

        return $rows;
    }
}
