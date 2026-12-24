<x-mail::message>
# {{ __('Your sign-in code') }}

{{ __('Type this code to sign in to My account at :company.', ['company' => $company]) }}

<x-mail::code>{{ $code }}</x-mail::code>

{{ __('It works for :minutes minutes. Never share it with anyone.', ['minutes' => $minutes]) }}

{{ __('Did you not ask for it? Then you can ignore this email.') }}
</x-mail::message>
