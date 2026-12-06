@component('layouts.app', ['title' => __('approval::screens.inbox.title')])
    <x-ui.page-header :title="__('approval::screens.inbox.title')" />

    <nav class="mb-6 flex flex-wrap gap-2" aria-label="{{ __('approval::screens.inbox.title') }}">
        @foreach (['waiting' => 'waiting', 'delegated' => 'delegated', 'done' => 'done'] as $key => $label)
            <a
                href="{{ route('app.approval.inbox.index', array_merge(request()->except('page'), ['tab' => $key])) }}"
                class="rounded-md px-3 py-2 text-sm {{ $tab === $key ? 'bg-accent-50 text-accent-800' : 'text-ink-muted hover:bg-surface-muted' }}"
            >
                {{ __('approval::screens.inbox.'.$label) }}
            </a>
        @endforeach
    </nav>

    <form method="get" class="mb-4 flex flex-wrap gap-3">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <x-ui.input name="type" :value="$filters['type'] ?? ''" :placeholder="__('approval::screens.inbox.type')" />
        <x-ui.button type="submit" variant="secondary" size="sm">Filter</x-ui.button>
    </form>

    @if ($requests->isEmpty())
        <x-ui.empty-state :title="__('approval::screens.inbox.empty')" />
    @else
        <form method="post" action="{{ route('app.approval.requests.bulk_approve') }}">
            @csrf
            <x-ui.table>
                <x-slot:head>
                    <tr>
                        <th class="px-3 py-2"></th>
                        <th class="px-3 py-2 text-start">{{ __('approval::screens.requests.number') }}</th>
                        <th class="px-3 py-2 text-start">{{ __('approval::screens.inbox.type') }}</th>
                        <th class="px-3 py-2 text-start">{{ __('approval::screens.inbox.requester') }}</th>
                        <th class="px-3 py-2 text-start">{{ __('approval::screens.inbox.status') }}</th>
                        <th class="px-3 py-2 text-start">{{ __('approval::screens.inbox.age') }}</th>
                    </tr>
                </x-slot:head>
                @foreach ($requests as $item)
                    @php
                        $stale = $item->submitted_at && $item->submitted_at->lt(now()->subHours(24));
                    @endphp
                    <tr>
                        <td>
                            <input type="checkbox" name="request_ids[]" value="{{ $item->uuid }}" class="rounded border-border-strong">
                        </td>
                        <td>
                            <a class="text-accent-700 underline" href="{{ route('app.approval.requests.show', $item->uuid) }}">
                                <bdi dir="ltr">{{ $item->request_no }}</bdi>
                            </a>
                        </td>
                        <td>{{ $item->request_type }}</td>
                        <td>{{ $item->requester?->name }}</td>
                        <td>{{ $item->status->label() }}</td>
                        <td>
                            @if ($stale)
                                <x-ui.badge tone="warning">{{ __('approval::screens.inbox.stale') }}</x-ui.badge>
                            @else
                                <x-ui.date :value="$item->submitted_at" />
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
            <div class="mt-4">
                <x-ui.button type="submit" variant="secondary">{{ __('approval::screens.requests.approve') }}</x-ui.button>
            </div>
        </form>
        <div class="mt-4">{{ $requests->links() }}</div>
    @endif
@endcomponent
