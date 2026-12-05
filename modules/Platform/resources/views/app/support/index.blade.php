@component('layouts.app', ['title' => __('platform::screens.support.grants_title')])
    <x-ui.page-header :title="__('platform::screens.support.grants_title')" />
    @if ($grants->isEmpty())
        <p class="text-sm text-ink-muted">{{ __('platform::screens.support.empty') }}</p>
    @else
        <ul class="space-y-4 text-sm">
            @foreach ($grants as $grant)
                <li class="rounded-md border border-border p-4">
                    <p>{{ $grant->status->label() }} — {{ $grant->reason }}</p>
                    @if ($grant->status->value === 'requested')
                        <form method="post" action="{{ route('app.platform.support_access_grants.approve', $grant->uuid) }}" class="mt-2">
                            @csrf
                            <x-ui.button type="submit" size="sm">{{ __('platform::screens.support.approve') }}</x-ui.button>
                        </form>
                        <form method="post" action="{{ route('app.platform.support_access_grants.reject', $grant->uuid) }}" class="mt-2 grid gap-2">
                            @csrf
                            <x-ui.field :label="__('platform::screens.support.reason')" for="reject_reason_{{ $grant->uuid }}" required>
                                <textarea name="reason" id="reject_reason_{{ $grant->uuid }}" rows="2" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required minlength="10"></textarea>
                            </x-ui.field>
                            <x-ui.button type="submit" size="sm" variant="secondary">{{ __('platform::screens.support.reject') }}</x-ui.button>
                        </form>
                    @elseif ($grant->isActive())
                        <form method="post" action="{{ route('app.platform.support_access_grants.revoke', $grant->uuid) }}" class="mt-2 grid gap-2">
                            @csrf
                            <x-ui.field :label="__('platform::screens.support.reason')" for="revoke_reason_{{ $grant->uuid }}" required>
                                <textarea name="reason" id="revoke_reason_{{ $grant->uuid }}" rows="2" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required minlength="10"></textarea>
                            </x-ui.field>
                            <x-ui.button type="submit" size="sm" variant="danger">{{ __('platform::screens.support.revoke') }}</x-ui.button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
@endcomponent
