@component('layouts.platform', ['title' => __('platform::screens.health.title')])
    <x-ui.page-header :title="__('platform::screens.health.title')" />
    <section class="mb-6">
        <h2 class="mb-2 text-base font-semibold">{{ __('platform::screens.health.queues') }}</h2>
        @if ($queues === null)
            <p class="text-sm text-ink-muted">{{ __('platform::screens.health.unavailable') }}</p>
        @else
            <ul class="text-sm">
                @foreach ($queues as $queue)
                    <li>{{ $queue['name'] }} — {{ __('platform::screens.health.size') }} {{ $queue['size'] }}</li>
                @endforeach
            </ul>
        @endif
    </section>
    <section class="mb-6">
        <h2 class="mb-2 text-base font-semibold">{{ __('platform::screens.health.gotenberg') }}</h2>
        <p class="text-sm">{{ $gotenberg === 'ok' ? __('platform::screens.health.available') : __('platform::screens.health.unavailable') }}</p>
    </section>
    <section class="mb-6">
        <h2 class="mb-2 text-base font-semibold">{{ __('platform::screens.health.webhooks') }}</h2>
        <p class="text-sm">{{ $webhook_failures }}</p>
    </section>
    <section id="platform-sms" class="mb-6" aria-labelledby="platform-sms-heading">
        <h2 id="platform-sms-heading" class="mb-2 text-base font-semibold">{{ __('platform::screens.health.sms_fallback') }}</h2>
        <p class="text-sm text-ink-muted">{{ __('platform::screens.health.sms_fallback_help') }}</p>

        <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-ink-muted">{{ __('platform::screens.health.sms_status') }}</dt>
                <dd>
                    @if (! $platformSms['configured'])
                        <x-ui.badge tone="warning">{{ __('platform::screens.health.sms_not_configured') }}</x-ui.badge>
                    @elseif ($platformSms['is_active'])
                        <x-ui.badge tone="success">{{ __('platform::screens.health.sms_active') }}</x-ui.badge>
                    @else
                        <x-ui.badge>{{ __('platform::screens.health.sms_inactive') }}</x-ui.badge>
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-ink-muted">{{ __('platform::screens.health.sms_driver') }}</dt>
                <dd>{{ $platformSms['driver'] ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-ink-muted">{{ __('platform::screens.health.sms_sender') }}</dt>
                <dd dir="ltr">{{ $platformSms['sender_id'] ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-ink-muted">{{ __('platform::screens.health.sms_updated') }}</dt>
                <dd>
                    @if ($platformSms['updated_at'])
                        <x-ui.date :value="$platformSms['updated_at']" format="datetime" />
                    @else
                        —
                    @endif
                </dd>
            </div>
        </dl>

        @if ($canManagePlatformSms && \Illuminate\Support\Facades\Route::has('platform.notification.platform_sms_provider.update'))
            <form method="post" action="{{ route('platform.notification.platform_sms_provider.update') }}" class="mt-4 max-w-3xl space-y-4 rounded-lg border border-border bg-surface p-4" autocomplete="off">
                @csrf
                @method('PUT')

                <div class="grid gap-4 md:grid-cols-3">
                    <x-ui.field :label="__('platform::screens.health.sms_driver')" for="platform_sms_driver" required :error="$errors->first('driver')">
                        <select id="platform_sms_driver" name="driver" required class="h-11 md:h-10 w-full rounded-md border border-border-strong bg-surface px-3 text-base md:text-sm text-ink">
                            @foreach (app()->isProduction() ? ['http'] : ['http', 'log'] as $driver)
                                <option value="{{ $driver }}" @selected(old('driver', $platformSms['driver'] ?? 'http') === $driver)>{{ __('platform::screens.health.sms_drivers.'.$driver) }}</option>
                            @endforeach
                        </select>
                    </x-ui.field>
                    <x-ui.field :label="__('platform::screens.health.sms_sender')" for="platform_sms_sender" :error="$errors->first('sender')">
                        <x-ui.input id="platform_sms_sender" name="sender" :value="old('sender', $platformSms['sender_id'])" maxlength="20" dir="ltr" />
                    </x-ui.field>
                    <x-ui.field :label="__('platform::screens.health.sms_rate_limit')" for="platform_sms_rate" :error="$errors->first('rate_limit_per_minute')">
                        <x-ui.input id="platform_sms_rate" name="rate_limit_per_minute" type="number" min="1" max="6000" :value="old('rate_limit_per_minute', $platformSms['rate_limit_per_minute'])" />
                    </x-ui.field>
                </div>

                <label class="flex items-center gap-2 text-sm text-ink">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" class="size-5 rounded border-border-strong text-primary" @checked((bool) old('is_active', $platformSms['configured'] ? $platformSms['is_active'] : true))>
                    <span>{{ __('platform::screens.health.sms_active') }}</span>
                </label>

                <x-ui.field
                    :label="__('platform::screens.health.sms_credentials')"
                    for="platform_sms_credentials"
                    :help="$platformSms['configured'] ? __('platform::screens.health.sms_credentials_keep') : __('platform::screens.health.sms_credentials_help')"
                    :error="$errors->first('credentials')"
                >
                    <textarea
                        id="platform_sms_credentials"
                        name="credentials"
                        rows="6"
                        dir="ltr"
                        spellcheck="false"
                        autocomplete="off"
                        class="w-full rounded-md border border-border-strong bg-surface px-3 py-2 font-mono text-xs text-ink shadow-xs focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                    ></textarea>
                </x-ui.field>

                <x-ui.button type="submit">{{ __('platform::screens.health.sms_save') }}</x-ui.button>
            </form>
        @endif
    </section>
    <section>
        <h2 class="mb-2 text-base font-semibold">{{ __('platform::screens.health.failed') }}</h2>
        @if ($failed_jobs === [])
            <p class="text-sm text-ink-muted">{{ __('platform::screens.health.empty_failed') }}</p>
        @else
            <ul class="space-y-2 text-sm">
                @foreach ($failed_jobs as $job)
                    <li class="flex items-center gap-2">
                        <span>{{ $job['queue'] }}</span>
                        <form method="post" action="{{ route('platform.platform.health.retry', $job['uuid']) }}">@csrf<x-ui.button type="submit" size="sm" variant="secondary">{{ __('platform::screens.health.retry') }}</x-ui.button></form>
                        <form method="post" action="{{ route('platform.platform.health.discard', $job['uuid']) }}">@csrf<x-ui.button type="submit" size="sm" variant="danger">{{ __('platform::screens.health.discard') }}</x-ui.button></form>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endcomponent
