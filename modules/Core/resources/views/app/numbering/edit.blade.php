@component('layouts.app', ['title' => __('core::screens.numbering.title')])
    <x-ui.page-header :title="__('core::screens.numbering.title')" />

    @if ($rows === [])
        <x-ui.empty-state :title="__('core::screens.numbering.empty')" />
    @else
        @foreach ($rows as $row)
            <form method="post" action="{{ route('app.core.numbering.update') }}" class="mb-6 grid max-w-xl gap-4 rounded-lg border border-border bg-surface p-4">
                @csrf
                @method('PUT')
                <input type="hidden" name="sequence_key" value="{{ $row['key'] }}">
                <x-ui.field :label="__('core::screens.numbering.key')" for="key-{{ $row['key'] }}">
                    <x-ui.input :id="'key-'.$row['key']" :value="$row['key']" readonly />
                </x-ui.field>
                <x-ui.field :label="__('core::screens.numbering.format')" :for="'format-'.$row['key']" required>
                    <x-ui.input :id="'format-'.$row['key']" name="format" :value="old('format', $row['format'])" required />
                </x-ui.field>
                <x-ui.field :label="__('core::screens.numbering.next')" :for="'next-'.$row['key']">
                    <x-ui.input :id="'next-'.$row['key']" name="next_value" type="number" :value="old('next_value', $row['next'])" />
                </x-ui.field>
                <p class="text-sm text-ink-muted">
                    {{ __('core::screens.numbering.preview') }}
                    <bdi dir="ltr">{{ $row['preview'] }}</bdi>
                </p>
                <x-ui.button type="submit">{{ __('core::screens.numbering.save') }}</x-ui.button>
            </form>
        @endforeach
    @endif
@endcomponent
