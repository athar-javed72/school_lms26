@php
    use Modules\Notification\Enums\NotificationChannel;

    $checkboxClass = 'size-5 rounded border-border-strong text-primary focus-visible:outline-2 focus-visible:outline-focus';
    $selectedRoles = (array) old('roles', $submitted['roles'] ?? []);
    $selectedChannels = (array) old('channels', $submitted['channels'] ?? ['in_app']);
    $selectedBranch = (string) old('branch_id', $submitted['branch_id'] ?? (\Modules\Core\Tenancy\Tenancy::current()->activeBranchId ?? ''));
@endphp

@component('layouts.app', ['title' => __('notification::screens.broadcasts.title')])
    <x-ui.page-header :title="__('notification::screens.broadcasts.title')" :subtitle="__('notification::screens.broadcasts.subtitle')" />

    <form method="post" action="{{ route('app.notification.broadcasts.estimate') }}" class="mt-4 max-w-4xl space-y-6">
        @csrf

        <x-ui.card :title="__('notification::screens.broadcasts.audience')">
            <fieldset>
                <legend class="text-sm font-medium text-ink">
                    {{ __('notification::screens.broadcasts.roles') }}
                    <span class="text-danger-text" aria-hidden="true">*</span>
                </legend>
                <div class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($roles as $role)
                        <label class="flex items-center gap-2 text-sm text-ink">
                            <input
                                type="checkbox"
                                name="roles[]"
                                value="{{ $role->slug }}"
                                class="{{ $checkboxClass }}"
                                @checked(in_array($role->slug, $selectedRoles, true))
                            >
                            <span>{{ $role->localizedName() }}</span>
                        </label>
                    @endforeach
                </div>
                @error('roles')
                    <p class="mt-2 text-xs font-medium text-danger-text" role="alert">{{ $message }}</p>
                @enderror
            </fieldset>

            <x-ui.field class="mt-4 max-w-sm" :label="__('notification::screens.broadcasts.branch')" for="branch_id" :error="$errors->first('branch_id')">
                <select id="branch_id" name="branch_id" class="h-11 md:h-10 w-full rounded-md border border-border-strong bg-surface px-3 text-base md:text-sm text-ink">
                    <option value="">{{ __('notification::screens.broadcasts.all_branches') }}</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected($selectedBranch === (string) $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </x-ui.field>

            <fieldset class="mt-4">
                <legend class="text-sm font-medium text-ink">
                    {{ __('notification::screens.broadcasts.channels') }}
                    <span class="text-danger-text" aria-hidden="true">*</span>
                </legend>
                <div class="mt-2 flex flex-wrap gap-6">
                    @foreach (NotificationChannel::supported() as $channel)
                        <label class="flex items-center gap-2 text-sm text-ink">
                            <input
                                type="checkbox"
                                name="channels[]"
                                value="{{ $channel->value }}"
                                class="{{ $checkboxClass }}"
                                @checked(in_array($channel->value, $selectedChannels, true))
                            >
                            <span>{{ $channel->label() }}</span>
                        </label>
                    @endforeach
                </div>
                @error('channels')
                    <p class="mt-2 text-xs font-medium text-danger-text" role="alert">{{ $message }}</p>
                @enderror
            </fieldset>
        </x-ui.card>

        <x-ui.card :title="__('notification::screens.broadcasts.message')">
            <div class="grid gap-6 lg:grid-cols-2">
                <div class="space-y-4" lang="en" dir="ltr">
                    <x-ui.field :label="__('notification::screens.broadcasts.title_en')" for="title" required :error="$errors->first('title')">
                        <x-ui.input id="title" name="title" :value="old('title', $submitted['title'] ?? '')" maxlength="150" required />
                    </x-ui.field>
                    <x-notification.message-field
                        name="message"
                        :label="__('notification::screens.broadcasts.message_en')"
                        :value="old('message', $submitted['message'] ?? '')"
                        locale="en"
                        :sms="true"
                        :maxlength="1000"
                        :error="$errors->first('message')"
                        required
                    />
                </div>
                <div class="space-y-4" lang="ur" dir="rtl">
                    <x-ui.field :label="__('notification::screens.broadcasts.title_ur')" for="title_ur" :help="__('notification::screens.broadcasts.urdu_fallback')" :error="$errors->first('title_ur')">
                        <x-ui.input id="title_ur" name="title_ur" :value="old('title_ur', $submitted['title_ur'] ?? '')" maxlength="150" dir="rtl" lang="ur" />
                    </x-ui.field>
                    <x-notification.message-field
                        name="message_ur"
                        :label="__('notification::screens.broadcasts.message_ur')"
                        :value="old('message_ur', $submitted['message_ur'] ?? '')"
                        locale="ur"
                        :sms="true"
                        :maxlength="1000"
                        :error="$errors->first('message_ur')"
                    />
                </div>
            </div>
        </x-ui.card>

        <div class="flex flex-wrap items-center gap-3">
            <x-ui.button type="submit" icon="bar-chart-3">{{ __('notification::screens.broadcasts.estimate') }}</x-ui.button>
            <p class="text-xs text-ink-muted">{{ __('notification::screens.broadcasts.estimate_help') }}</p>
        </div>
    </form>

    @if ($estimate)
        <x-ui.card class="mt-6 max-w-4xl" :title="__('notification::screens.broadcasts.estimate_title')" id="broadcast-estimate">
            <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <dt class="text-xs text-ink-muted">{{ __('notification::screens.broadcasts.recipients') }}</dt>
                    <dd class="text-2xl font-semibold text-ink">@number($estimate->recipients)</dd>
                </div>
                @foreach ($submitted['channels'] ?? [] as $channelValue)
                    <div>
                        <dt class="text-xs text-ink-muted">{{ __('notification::screens.broadcasts.reachable', ['channel' => NotificationChannel::from($channelValue)->label()]) }}</dt>
                        <dd class="text-2xl font-semibold text-ink">@number($estimate->reachable($channelValue))</dd>
                    </div>
                @endforeach
            </dl>

            @if (in_array('sms', $submitted['channels'] ?? [], true))
                <dl class="mt-4 grid gap-4 border-t border-border pt-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <dt class="text-xs text-ink-muted">{{ __('notification::screens.broadcasts.segments_en') }}</dt>
                        <dd class="text-lg font-semibold text-ink">{{ $estimate->segmentsEnglish }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-ink-muted">{{ __('notification::screens.broadcasts.segments_ur') }}</dt>
                        <dd class="text-lg font-semibold text-ink">{{ $estimate->segmentsUrdu }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-ink-muted">{{ __('notification::screens.broadcasts.total_segments') }}</dt>
                        <dd class="text-lg font-semibold text-ink">@number($estimate->totalSegments)</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-ink-muted">{{ __('notification::screens.broadcasts.remaining_credits') }}</dt>
                        <dd class="text-lg font-semibold text-ink">
                            @if ($estimate->remainingCredits === null)
                                {{ __('notification::screens.broadcasts.unlimited') }}
                            @else
                                @number($estimate->remainingCredits)
                            @endif
                        </dd>
                    </div>
                </dl>

                @if ($estimate->englishIsUnicode)
                    <x-ui.alert tone="info" class="mt-4">{{ __('notification::screens.broadcasts.unicode_note') }}</x-ui.alert>
                @endif

                @if ($estimate->exceedsCredits())
                    <x-ui.alert tone="danger" class="mt-4">
                        {{ __('notification::errors.broadcast_credits_exceeded', ['segments' => $estimate->totalSegments, 'remaining' => (int) $estimate->remainingCredits]) }}
                    </x-ui.alert>
                @endif
            @endif

            <div class="mt-6 flex flex-wrap items-center gap-3">
                @if (! $canPublish)
                    <x-ui.button icon="megaphone" :disabled="true" :reason="__('notification::screens.broadcasts.publish_denied')">
                        {{ __('notification::screens.broadcasts.publish') }}
                    </x-ui.button>
                @elseif ($estimate->recipients === 0)
                    <x-ui.button icon="megaphone" :disabled="true" :reason="__('notification::errors.broadcast_no_recipients')">
                        {{ __('notification::screens.broadcasts.publish') }}
                    </x-ui.button>
                @elseif (in_array('sms', $submitted['channels'] ?? [], true) && $estimate->exceedsCredits())
                    <x-ui.button icon="megaphone" :disabled="true" :reason="__('notification::screens.broadcasts.publish_blocked_credits')">
                        {{ __('notification::screens.broadcasts.publish') }}
                    </x-ui.button>
                @else
                    <x-ui.confirm-dialog
                        :level="2"
                        :title="__('notification::screens.broadcasts.confirm_title')"
                        :description="trans_choice('notification::screens.broadcasts.confirm_description', $estimate->recipients, ['count' => $estimate->recipients])"
                        :confirm-label="__('notification::screens.broadcasts.publish')"
                        :reason="__('notification::screens.broadcasts.reason')"
                        :action="route('app.notification.broadcasts.store')"
                    >
                        <x-slot:trigger>
                            <x-ui.button icon="megaphone">{{ __('notification::screens.broadcasts.publish') }}</x-ui.button>
                        </x-slot:trigger>

                        <p class="font-medium">{{ $submitted['title'] ?? '' }}</p>
                        <p class="mt-1 whitespace-pre-line break-words">{{ $submitted['message'] ?? '' }}</p>

                        @foreach ($submitted['roles'] ?? [] as $roleSlug)
                            <input type="hidden" name="roles[]" value="{{ $roleSlug }}">
                        @endforeach
                        @foreach ($submitted['channels'] ?? [] as $channelValue)
                            <input type="hidden" name="channels[]" value="{{ $channelValue }}">
                        @endforeach
                        <input type="hidden" name="branch_id" value="{{ $submitted['branch_id'] ?? '' }}">
                        <input type="hidden" name="title" value="{{ $submitted['title'] ?? '' }}">
                        <input type="hidden" name="title_ur" value="{{ $submitted['title_ur'] ?? '' }}">
                        <input type="hidden" name="message" value="{{ $submitted['message'] ?? '' }}">
                        <input type="hidden" name="message_ur" value="{{ $submitted['message_ur'] ?? '' }}">
                    </x-ui.confirm-dialog>
                @endif
            </div>
        </x-ui.card>
    @endif
@endcomponent
