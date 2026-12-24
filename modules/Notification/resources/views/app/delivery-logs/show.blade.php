@php
    use Modules\Notification\Support\EventLabels;

    $timezone = \Modules\Core\Tenancy\Tenancy::current()->timezone ?? 'Asia/Karachi';
    $isUrdu = $dispatch->locale === 'ur';
@endphp

@component('layouts.app', ['title' => __('notification::screens.delivery_logs.show_title')])
    <x-ui.page-header
        :title="EventLabels::event($dispatch->event_key)"
        :subtitle="__('notification::screens.delivery_logs.show_title').' #'.$dispatch->id"
        :breadcrumbs="[
            ['label' => __('notification::screens.delivery_logs.title'), 'href' => route('app.notification.delivery_logs.index')],
            ['label' => '#'.$dispatch->id],
        ]"
    >
        <x-slot:actions>
            <x-notification.status :status="$dispatch->status" />
            @if ($canResend)
                <x-ui.confirm-dialog
                    :title="__('notification::screens.delivery_logs.resend_title')"
                    :description="__('notification::screens.delivery_logs.resend_description')"
                    :confirm-label="__('notification::screens.delivery_logs.resend')"
                    :action="route('app.notification.delivery_logs.resend', $dispatch->id)"
                >
                    <x-slot:trigger>
                        <x-ui.button icon="reply">{{ __('notification::screens.delivery_logs.resend') }}</x-ui.button>
                    </x-slot:trigger>
                </x-ui.confirm-dialog>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mt-4 grid gap-4 lg:grid-cols-3">
        <x-ui.card :title="__('notification::screens.delivery_logs.details')" class="lg:col-span-1">
            <dl class="space-y-3 text-sm">
                <div>
                    <dt class="text-ink-muted">{{ __('notification::screens.delivery_logs.recipient') }}</dt>
                    <dd class="text-ink">
                        @if ($recipient)
                            <span class="block">{{ $recipient->name }}</span>
                        @endif
                        <span class="block font-mono text-xs" dir="ltr">{{ $dispatch->recipient_address }}</span>
                    </dd>
                </div>
                <div>
                    <dt class="text-ink-muted">{{ __('notification::screens.delivery_logs.channel') }}</dt>
                    <dd class="text-ink">{{ $dispatch->channel->label() }}</dd>
                </div>
                <div>
                    <dt class="text-ink-muted">{{ __('notification::screens.delivery_logs.created') }}</dt>
                    <dd class="text-ink"><x-ui.date :value="$dispatch->created_at" format="datetime" :timezone="$timezone" /></dd>
                </div>
                @if ($dispatch->scheduled_for)
                    <div>
                        <dt class="text-ink-muted">{{ __('notification::screens.delivery_logs.scheduled_for') }}</dt>
                        <dd class="text-ink"><x-ui.date :value="$dispatch->scheduled_for" format="datetime" :timezone="$timezone" /></dd>
                    </div>
                @endif
                @if ($dispatch->sent_at)
                    <div>
                        <dt class="text-ink-muted">{{ __('notification::screens.delivery_logs.sent_at') }}</dt>
                        <dd class="text-ink"><x-ui.date :value="$dispatch->sent_at" format="datetime" :timezone="$timezone" /></dd>
                    </div>
                @endif
                @if ($dispatch->delivered_at)
                    <div>
                        <dt class="text-ink-muted">{{ __('notification::screens.delivery_logs.delivered_at') }}</dt>
                        <dd class="text-ink"><x-ui.date :value="$dispatch->delivered_at" format="datetime" :timezone="$timezone" /></dd>
                    </div>
                @endif
                @if ($dispatch->segments !== null)
                    <div>
                        <dt class="text-ink-muted">{{ __('notification::screens.delivery_logs.segments') }}</dt>
                        <dd class="text-ink">{{ $dispatch->segments }}</dd>
                    </div>
                @endif
                @if ($dispatch->provider_message_id)
                    <div>
                        <dt class="text-ink-muted">{{ __('notification::screens.delivery_logs.provider_message_id') }}</dt>
                        <dd class="break-all font-mono text-xs text-ink" dir="ltr">{{ $dispatch->provider_message_id }}</dd>
                    </div>
                @endif
            </dl>
        </x-ui.card>

        <x-ui.card :title="__('notification::screens.delivery_logs.message')" class="lg:col-span-2">
            <div lang="{{ $dispatch->locale }}" dir="{{ $isUrdu ? 'rtl' : 'ltr' }}">
                @if ($dispatch->rendered_subject)
                    <p class="font-medium text-ink">{{ $dispatch->rendered_subject }}</p>
                @endif
                <p class="mt-2 whitespace-pre-line break-words text-sm text-ink">{{ $dispatch->rendered_body }}</p>
            </div>
            @if ($dispatch->status === \Modules\Notification\Enums\DispatchStatus::Failed && ! $canResend)
                <p class="mt-4 text-xs text-ink-muted">{{ __('notification::screens.delivery_logs.resend_unavailable') }}</p>
            @endif
        </x-ui.card>
    </div>

    <section class="mt-6" aria-labelledby="attempts-heading">
        <h2 id="attempts-heading" class="mb-2 text-base font-semibold text-ink">{{ __('notification::screens.delivery_logs.attempts') }}</h2>
        @if ($dispatch->attempts->isEmpty())
            <x-ui.empty-state icon="clock" :title="__('notification::screens.delivery_logs.no_attempts')" />
        @else
            <x-ui.table density="compact" :caption="__('notification::screens.delivery_logs.attempts')">
                <x-slot:head>
                    <tr>
                        <th scope="col" class="px-4 py-2 text-start">#</th>
                        <th scope="col" class="px-4 py-2 text-start">{{ __('notification::screens.delivery_logs.time') }}</th>
                        <th scope="col" class="px-4 py-2 text-start">{{ __('notification::screens.delivery_logs.status') }}</th>
                        <th scope="col" class="px-4 py-2 text-start">{{ __('notification::screens.delivery_logs.response_code') }}</th>
                        <th scope="col" class="px-4 py-2 text-start">{{ __('notification::screens.delivery_logs.error') }}</th>
                    </tr>
                </x-slot:head>
                @foreach ($dispatch->attempts as $attempt)
                    <tr>
                        <td>{{ $attempt->attempt_no }}</td>
                        <td class="whitespace-nowrap"><x-ui.date :value="$attempt->created_at" format="datetime" :timezone="$timezone" /></td>
                        <td>
                            <x-ui.badge :tone="$attempt->status->value === 'succeeded' ? 'success' : ($attempt->status->value === 'failed' ? 'danger' : 'neutral')">
                                {{ $attempt->status->label() }}
                            </x-ui.badge>
                        </td>
                        <td class="font-mono text-xs" dir="ltr">{{ $attempt->response_code ?? '—' }}</td>
                        <td class="break-words text-xs text-ink-muted">{{ $attempt->error ?? '—' }}</td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </section>
@endcomponent
