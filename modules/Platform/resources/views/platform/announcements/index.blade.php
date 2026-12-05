@component('layouts.platform', ['title' => __('platform::screens.announcements.title')])
    <x-ui.page-header :title="__('platform::screens.announcements.title')" />
    <form method="post" action="{{ route('platform.platform.announcements.store') }}" class="mb-8 grid max-w-xl gap-4">
        @csrf
        <x-ui.field :label="__('platform::screens.announcements.heading')" for="title" required>
            <x-ui.input name="title" id="title" required />
        </x-ui.field>
        <x-ui.field :label="__('platform::screens.announcements.body')" for="body" required>
            <textarea name="body" id="body" rows="4" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required></textarea>
        </x-ui.field>
        <x-ui.field :label="__('platform::screens.announcements.audience')" for="audience" required>
            <select name="audience" id="audience" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                @foreach (\Modules\Platform\Enums\AnnouncementAudience::cases() as $audience)
                    <option value="{{ $audience->value }}">{{ $audience->label() }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('platform::screens.announcements.plan')" for="plan_id">
            <select name="plan_id" id="plan_id" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                <option value="">{{ __('ui.not_set') }}</option>
                @foreach ($plans as $plan)
                    <option value="{{ $plan->id }}">{{ $plan->name }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('platform::screens.announcements.starts_at')" for="starts_at">
            <x-ui.input name="starts_at" id="starts_at" type="datetime-local" />
        </x-ui.field>
        <x-ui.field :label="__('platform::screens.announcements.ends_at')" for="ends_at">
            <x-ui.input name="ends_at" id="ends_at" type="datetime-local" />
        </x-ui.field>
        <label class="flex items-center gap-2 text-sm" for="publish">
            <input type="checkbox" name="publish" id="publish" value="1">
            <span>{{ __('platform::screens.announcements.publish') }}</span>
        </label>
        <x-ui.button type="submit">{{ __('organization::screens.save') }}</x-ui.button>
    </form>
    @if ($announcements->isEmpty())
        <p class="text-sm text-ink-muted">{{ __('platform::screens.announcements.empty') }}</p>
    @else
        <ul class="space-y-2 text-sm">
            @foreach ($announcements as $announcement)
                <li>{{ $announcement->title }}</li>
            @endforeach
        </ul>
    @endif
@endcomponent
