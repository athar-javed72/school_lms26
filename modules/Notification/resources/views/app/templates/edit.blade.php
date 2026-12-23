@php
    use Modules\Notification\Support\EventLabels;

    $isCustomized = $texts['en']['customized'] || $texts['ur']['customized'];
@endphp

@component('layouts.app', ['title' => __('notification::screens.templates.edit_title')])
    <x-ui.page-header
        :title="EventLabels::event($definition->eventKey).' — '.$channel->label()"
        :subtitle="__('notification::screens.templates.edit_subtitle')"
        :breadcrumbs="[
            ['label' => __('notification::screens.templates.title'), 'href' => route('app.notification.templates.index')],
            ['label' => EventLabels::event($definition->eventKey)],
        ]"
    >
        <x-slot:actions>
            <x-ui.badge :tone="$isCustomized ? 'primary' : 'neutral'">
                {{ $isCustomized ? __('notification::screens.templates.customized') : __('notification::screens.templates.default') }}
            </x-ui.badge>
            @if ($isCustomized)
                @can('delete', \Modules\Notification\Models\NotificationTemplate::class)
                    <x-ui.confirm-dialog
                        :title="__('notification::screens.templates.reset_title')"
                        :description="__('notification::screens.templates.reset_description')"
                        :confirm-label="__('notification::screens.templates.reset')"
                        :action="route('app.notification.templates.reset', ['event' => $definition->eventKey, 'channel' => $channel->value])"
                        method="DELETE"
                    >
                        <x-slot:trigger>
                            <x-ui.button variant="secondary" icon="undo">{{ __('notification::screens.templates.reset') }}</x-ui.button>
                        </x-slot:trigger>
                    </x-ui.confirm-dialog>
                @endcan
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @if ($definition->sensitivePlaceholders !== [])
        <x-ui.alert tone="warning" class="mt-4">
            {{ __('notification::screens.templates.sensitive_note', ['placeholders' => implode(', ', $definition->sensitivePlaceholders)]) }}
        </x-ui.alert>
    @endif

    <form
        method="post"
        action="{{ route('app.notification.templates.update', ['event' => $definition->eventKey, 'channel' => $channel->value]) }}"
        class="mt-4 space-y-6"
    >
        @csrf
        @method('PUT')

        <div class="grid gap-6 lg:grid-cols-2">
            @foreach (['en', 'ur'] as $locale)
                @php
                    $text = $texts[$locale];
                    $isUrdu = $locale === 'ur';
                @endphp
                <x-ui.card :title="__('notification::screens.templates.locale_'.$locale)">
                    <div class="space-y-4" lang="{{ $locale }}" dir="{{ $isUrdu ? 'rtl' : 'ltr' }}">
                        @if ($hasSubject)
                            <x-ui.field
                                :label="$channel->value === 'email' ? __('notification::screens.templates.subject') : __('notification::screens.templates.heading')"
                                :for="'subject_'.$locale"
                                :error="$errors->first($locale.'.subject')"
                            >
                                <x-ui.input
                                    :id="'subject_'.$locale"
                                    :name="$locale.'[subject]'"
                                    :value="old($locale.'.subject', $text['subject'])"
                                    :dir="$isUrdu ? 'rtl' : 'ltr'"
                                    :lang="$locale"
                                    maxlength="200"
                                />
                            </x-ui.field>
                        @endif

                        <x-notification.message-field
                            :name="$locale.'[body]'"
                            :id="'body_'.$locale"
                            :label="__('notification::screens.templates.body')"
                            :value="old($locale.'.body', $text['body'])"
                            :locale="$locale"
                            :samples="$samples"
                            :placeholders="$placeholders"
                            :sms="$channel->value === 'sms'"
                            :rows="$channel->value === 'email' ? 8 : 4"
                            :error="$errors->first($locale.'.body')"
                            required
                        />

                        <details class="rounded-md border border-border p-3 text-sm">
                            <summary class="cursor-pointer text-ink-muted">{{ __('notification::screens.templates.show_default') }}</summary>
                            @if ($hasSubject && $text['default_subject'])
                                <p class="mt-2 font-medium text-ink">{{ $text['default_subject'] }}</p>
                            @endif
                            <p class="mt-2 whitespace-pre-line break-words text-ink">{{ $text['default_body'] }}</p>
                        </details>
                    </div>
                </x-ui.card>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <x-ui.button type="submit">{{ __('notification::screens.templates.save') }}</x-ui.button>
            <x-ui.button variant="ghost" :href="route('app.notification.templates.index')">{{ __('notification::screens.common.cancel') }}</x-ui.button>
        </div>
    </form>
@endcomponent
