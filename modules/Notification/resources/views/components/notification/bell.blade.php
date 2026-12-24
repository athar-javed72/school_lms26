@props([
    'portal' => 'app',
    'inverse' => false,
])

@php
    $bellUser = auth()->user();
    $bellRoute = "{$portal}.notification.notifications.index";
    $bellVisible = $bellUser instanceof \Modules\Identity\Models\User && \Illuminate\Support\Facades\Route::has($bellRoute);
    $bellUnread = $bellVisible ? app(\Modules\Notification\Queries\NotificationCentreQuery::class)->unreadCount($bellUser) : 0;
    $bellLabel = $bellUnread > 0
        ? trans_choice('notification::screens.bell.unread', $bellUnread, ['count' => $bellUnread])
        : __('notification::screens.bell.label');
@endphp

@if ($bellVisible)
    <a
        href="{{ route($bellRoute) }}"
        {{ $attributes->merge(['class' => 'relative inline-flex size-11 items-center justify-center rounded-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus '.($inverse ? 'text-ink-inverse hover:bg-nav-active-bg' : 'text-ink hover:bg-surface-muted')]) }}
        aria-label="{{ $bellLabel }}"
        title="{{ $bellLabel }}"
        data-notification-bell
    >
        <x-ui.icon name="bell" size="size-5" />
        @if ($bellUnread > 0)
            <span class="absolute top-1.5 end-1.5 inline-flex min-w-5 items-center justify-center rounded-full bg-danger px-1 text-xs font-semibold leading-5 text-ink-inverse" aria-hidden="true">
                {{ $bellUnread > 99 ? '99+' : $bellUnread }}
            </span>
        @endif
    </a>
@endif
