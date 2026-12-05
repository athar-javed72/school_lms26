@component('mail::message')
# {{ __('identity::mail.otp.heading', ['purpose' => $purpose->label()]) }}

{{ __('identity::mail.otp.body', ['minutes' => $ttlMinutes]) }}

@component('mail::panel')
**{{ $code }}**
@endcomponent

@if (! empty($activationUrl))
{{ $activationUrl }}
@endif

{{ __('identity::mail.otp.footer', ['product' => config('darsora.product_name')]) }}
@endcomponent