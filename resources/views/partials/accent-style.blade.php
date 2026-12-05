@if (! empty($accentStyle))
    <style @if (! empty($cspNonce)) nonce="{{ $cspNonce }}" @endif>{{ $accentStyle }}</style>
@endif
