<x-mail::message>
# {{ __('identity::mail.password_changed.heading') }}

{{ __('identity::mail.password_changed.body') }}

{{ __('identity::mail.password_changed.footer', ['product' => $product]) }}
</x-mail::message>
