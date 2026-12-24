@component('layouts.platform', ['title' => __('notification::screens.centre.title')])
    <x-notification.centre
        :notifications="$notifications"
        :unread-count="$unreadCount"
        :unread-only="$unreadOnly"
        portal="platform"
    />
@endcomponent
