<x-mail::message>
@foreach ($paragraphs as $paragraph)
<p @if ($rtl) dir="rtl" style="text-align: right;" @endif>@foreach (preg_split('/\R/u', $paragraph) ?: [$paragraph] as $line){{ $line }}@if (! $loop->last)<br>@endif @endforeach</p>

@endforeach
@if (! empty($actionUrl))
<x-mail::button :url="$actionUrl">
{{ __('notification::mail.open') }}
</x-mail::button>
@endif
</x-mail::message>
