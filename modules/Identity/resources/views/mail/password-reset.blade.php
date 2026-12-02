@component('mail::message')
# {{ __('identity::mail.password_reset.heading') }}

{{ __('identity::mail.password_reset.body', ['minutes' => $ttlMinutes]) }}

@component('mail::button', ['url' => $resetUrl])
{{ __('identity::mail.password_reset.action') }}
@endcomponent

{{ __('identity::mail.password_reset.footer') }}
@endcomponent