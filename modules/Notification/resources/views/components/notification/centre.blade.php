@props([
    'notifications',
    'unreadCount' => 0,
    'unreadOnly' => false,
    'portal' => 'app',
])

<x-ui.page-header :title="__('notification::screens.centre.title')" :subtitle="trans_choice('notification::screens.centre.unread_summary', $unreadCount, ['count' => $unreadCount])">
    <x-slot:actions>
        <x-ui.button variant="secondary" icon="settings" :href="route($portal.'.notification.preferences.edit')">
            {{ __('notification::screens.centre.preferences') }}
        </x-ui.button>
        @if ($unreadCount > 0)
            <form method="post" action="{{ route($portal.'.notification.notifications.mark_all_read') }}">
                @csrf
                <x-ui.button type="submit" icon="check">{{ __('notification::screens.centre.mark_all_read') }}</x-ui.button>
            </form>
        @endif
    </x-slot:actions>
</x-ui.page-header>

<nav class="mt-4 flex gap-2" aria-label="{{ __('notification::screens.centre.filter_label') }}">
    <x-ui.button size="sm" :variant="$unreadOnly ? 'ghost' : 'secondary'" :href="route($portal.'.notification.notifications.index')" :aria-current="$unreadOnly ? null : 'page'">
        {{ __('notification::screens.centre.filter_all') }}
    </x-ui.button>
    <x-ui.button size="sm" :variant="$unreadOnly ? 'secondary' : 'ghost'" :href="route($portal.'.notification.notifications.index', ['filter' => 'unread'])" :aria-current="$unreadOnly ? 'page' : null">
        {{ __('notification::screens.centre.filter_unread') }}
    </x-ui.button>
</nav>

<div class="mt-4">
    @if ($notifications->isEmpty())
        <x-ui.empty-state
            icon="bell"
            :title="$unreadOnly ? __('notification::screens.centre.empty_unread') : __('notification::screens.centre.empty')"
            :body="__('notification::screens.centre.empty_body')"
        />
    @else
        <ul class="divide-y divide-border overflow-hidden rounded-lg border border-border bg-surface shadow-xs">
            @foreach ($notifications as $notification)
                @php
                    $data = is_array($notification->data) ? $notification->data : [];
                    $isUnread = $notification->read_at === null;
                    $url = is_string($data['url'] ?? null) && $data['url'] !== '' ? $data['url'] : null;
                @endphp
                <li @class(['flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-start sm:justify-between', 'bg-primary-tint' => $isUnread])>
                    <div class="flex min-w-0 items-start gap-3">
                        <span @class(['mt-1.5 inline-block size-2 shrink-0 rounded-full', 'bg-primary' => $isUnread, 'bg-transparent' => ! $isUnread]) aria-hidden="true"></span>
                        <div class="min-w-0">
                            <p @class(['text-sm text-ink break-words', 'font-semibold' => $isUnread])>
                                @if ($isUnread)
                                    <span class="sr-only">{{ __('notification::screens.centre.unread') }}:</span>
                                @endif
                                {{ (string) ($data['title'] ?? __('notification::screens.centre.untitled')) }}
                            </p>
                            @if (! empty($data['body']))
                                <p class="mt-0.5 whitespace-pre-line break-words text-sm text-ink-muted">{{ (string) $data['body'] }}</p>
                            @endif
                            <p class="mt-1 text-xs text-ink-subtle">
                                <x-ui.date :value="$notification->created_at" format="datetime" :timezone="\Modules\Core\Tenancy\Tenancy::current()->timezone ?? 'Asia/Karachi'" />
                            </p>
                        </div>
                    </div>

                    @if ($isUnread || $url !== null)
                        <form method="post" action="{{ route($portal.'.notification.notifications.mark_read', $notification->id) }}" class="flex shrink-0 gap-2">
                            @csrf
                            @if ($url !== null)
                                <input type="hidden" name="redirect" value="{{ $url }}">
                                <x-ui.button type="submit" size="sm" variant="secondary" icon-end="arrow-right">
                                    {{ __('notification::screens.centre.open') }}
                                </x-ui.button>
                            @else
                                <x-ui.button type="submit" size="sm" variant="ghost" icon="check">
                                    {{ __('notification::screens.centre.mark_read') }}
                                </x-ui.button>
                            @endif
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>

        <div class="mt-4">{{ $notifications->links() }}</div>
    @endif
</div>
