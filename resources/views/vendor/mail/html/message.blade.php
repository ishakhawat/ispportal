@inject('settings', App\Support\Settings::class)
@php($brand = $settings->brand())
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
@if ($brand['logo_url'])
{{-- The alt text shows the name when the reader's email app hides pictures. --}}
<img src="{{ url($brand['logo_url']) }}" class="logo" height="48" alt="{{ $brand['name'] }}">
@else
<img src="{{ url('/logo-mark.png') }}" class="logo" height="48" alt=""><br>
{{ $brand['name'] }}
@endif
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
© {{ date('Y') }} {{ $brand['name'] }}. {{ __('All rights reserved.') }}

{{ __('Powered by :name', ['name' => 'Sabiha IT']) }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
