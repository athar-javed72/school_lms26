@component('layouts.app', ['title' => __('notification::screens.providers.title')])
    <x-ui.page-header :title="__('notification::screens.providers.title')" :subtitle="__('notification::screens.providers.subtitle')">
        <x-slot:actions>
            @can('create', \Modules\Notification\Models\NotificationProvider::class)
                <x-ui.button icon="plus" :href="route('app.notification.providers.create')">{{ __('notification::screens.providers.add') }}</x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.alert tone="info" class="mt-4" :title="__('notification::screens.providers.fallback_title')">
        {{ __('notification::screens.providers.fallback_body') }}
    </x-ui.alert>

    <div class="mt-4">
        @if ($providers->isEmpty())
            <x-ui.empty-state icon="send" :title="__('notification::screens.providers.empty')" :body="__('notification::screens.providers.empty_body')" />
        @else
            <x-ui.table :caption="__('notification::screens.providers.title')">
                <x-slot:head>
                    <tr>
                        <th scope="col" class="px-4 py-2 text-start">{{ __('notification::screens.providers.name') }}</th>
                        <th scope="col" class="hidden px-4 py-2 text-start md:table-cell">{{ __('notification::screens.providers.role') }}</th>
                        <th scope="col" class="hidden px-4 py-2 text-start md:table-cell">{{ __('notification::screens.providers.credentials') }}</th>
                        <th scope="col" class="hidden px-4 py-2 text-start md:table-cell">{{ __('notification::screens.providers.last_test') }}</th>
                        <th scope="col" class="px-4 py-2 text-end"><span class="sr-only">{{ __('notification::screens.common.actions') }}</span></th>
                    </tr>
                </x-slot:head>
                @foreach ($providers as $provider)
                    <tr>
                        <td class="align-top">
                            <span class="block font-medium text-ink">{{ $provider->name }}</span>
                            <span class="block text-xs text-ink-muted">
                                {{ __('notification::screens.providers.drivers.'.$provider->driver) }}
                                @if ($provider->sender_id)
                                    · {{ __('notification::screens.providers.sender') }}: <span dir="ltr">{{ $provider->sender_id }}</span>
                                @endif
                            </span>
                            <div class="mt-2 space-y-1.5 md:hidden">
                                <div class="flex flex-wrap gap-1.5">
                                    @if ($provider->is_primary)
                                        <x-ui.badge tone="primary">{{ __('notification::screens.providers.primary') }}</x-ui.badge>
                                    @endif
                                    @if ($provider->is_fallback)
                                        <x-ui.badge tone="secondary">{{ __('notification::screens.providers.fallback') }}</x-ui.badge>
                                    @endif
                                    <x-ui.badge :tone="$provider->is_active ? 'success' : 'neutral'">
                                        {{ $provider->is_active ? __('notification::screens.providers.active') : __('notification::screens.providers.inactive') }}
                                    </x-ui.badge>
                                </div>
                                <div class="text-xs text-ink-muted">
                                    @if (($configured[$provider->id] ?? []) === [])
                                        <span>{{ __('notification::screens.providers.not_configured') }}</span>
                                    @else
                                        <span class="inline-flex flex-wrap items-center gap-1 text-ink">
                                            <x-ui.icon name="lock" size="size-3.5" />
                                            <span class="break-all font-mono" dir="ltr">{{ implode(', ', $configured[$provider->id]) }}</span>
                                        </span>
                                    @endif
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5 text-xs">
                                    @if ($provider->last_tested_at)
                                        <x-ui.badge :tone="$provider->last_test_status === 'ok' ? 'success' : 'danger'">
                                            {{ $provider->last_test_status === 'ok' ? __('notification::screens.providers.test_ok') : __('notification::screens.providers.test_failed_short') }}
                                        </x-ui.badge>
                                        <span class="text-ink-muted"><x-ui.date :value="$provider->last_tested_at" format="datetime" :timezone="\Modules\Core\Tenancy\Tenancy::current()->timezone ?? 'Asia/Karachi'" /></span>
                                    @else
                                        <span class="text-ink-muted">{{ __('notification::screens.providers.never_tested') }}</span>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="hidden md:table-cell">
                            <div class="flex flex-wrap gap-1.5">
                                @if ($provider->is_primary)
                                    <x-ui.badge tone="primary">{{ __('notification::screens.providers.primary') }}</x-ui.badge>
                                @endif
                                @if ($provider->is_fallback)
                                    <x-ui.badge tone="secondary">{{ __('notification::screens.providers.fallback') }}</x-ui.badge>
                                @endif
                                <x-ui.badge :tone="$provider->is_active ? 'success' : 'neutral'">
                                    {{ $provider->is_active ? __('notification::screens.providers.active') : __('notification::screens.providers.inactive') }}
                                </x-ui.badge>
                            </div>
                        </td>
                        <td class="hidden md:table-cell">
                            @if (($configured[$provider->id] ?? []) === [])
                                <span class="text-sm text-ink-muted">{{ __('notification::screens.providers.not_configured') }}</span>
                            @else
                                <span class="inline-flex items-center gap-1.5 text-sm text-ink">
                                    <x-ui.icon name="lock" size="size-4" />
                                    <span class="font-mono text-xs" dir="ltr">{{ implode(', ', $configured[$provider->id]) }}</span>
                                </span>
                            @endif
                        </td>
                        <td class="hidden md:table-cell">
                            @if ($provider->last_tested_at)
                                <x-ui.badge :tone="$provider->last_test_status === 'ok' ? 'success' : 'danger'">
                                    {{ $provider->last_test_status === 'ok' ? __('notification::screens.providers.test_ok') : __('notification::screens.providers.test_failed_short') }}
                                </x-ui.badge>
                                <span class="block text-xs text-ink-muted"><x-ui.date :value="$provider->last_tested_at" format="datetime" :timezone="\Modules\Core\Tenancy\Tenancy::current()->timezone ?? 'Asia/Karachi'" /></span>
                            @else
                                <span class="text-sm text-ink-muted">{{ __('notification::screens.providers.never_tested') }}</span>
                            @endif
                        </td>
                        <td class="align-top">
                            <div class="flex flex-wrap justify-end gap-2">
                                @can('test', $provider)
                                    <x-ui.modal :title="__('notification::screens.providers.test_title')" size="sm">
                                        <x-slot:trigger>
                                            <x-ui.button size="sm" variant="secondary" icon="send">{{ __('notification::screens.providers.test') }}</x-ui.button>
                                        </x-slot:trigger>

                                        @if ($actorMobile)
                                            <p class="text-sm text-ink">
                                                {{ __('notification::screens.providers.test_body') }}
                                                <span class="font-medium" dir="ltr">{{ \Illuminate\Support\Str::mask($actorMobile, '•', 4, max(0, mb_strlen($actorMobile) - 7)) }}</span>
                                            </p>
                                            <form method="post" action="{{ route('app.notification.providers.test', $provider->uuid) }}" class="mt-4 flex justify-end">
                                                @csrf
                                                <x-ui.button type="submit" icon="send">{{ __('notification::screens.providers.send_test') }}</x-ui.button>
                                            </form>
                                        @else
                                            <x-ui.alert tone="warning">{{ __('notification::errors.provider_test_no_mobile') }}</x-ui.alert>
                                        @endif
                                    </x-ui.modal>
                                @endcan

                                @can('update', $provider)
                                    <x-ui.button size="sm" variant="ghost" icon="file-pen" :href="route('app.notification.providers.edit', $provider->uuid)">
                                        {{ __('notification::screens.common.edit') }}
                                    </x-ui.button>
                                @endcan

                                @can('delete', $provider)
                                    <x-ui.confirm-dialog
                                        :title="__('notification::screens.providers.delete_title')"
                                        :description="__('notification::screens.providers.delete_description', ['name' => $provider->name])"
                                        :confirm-label="__('notification::screens.providers.delete')"
                                        :action="route('app.notification.providers.destroy', $provider->uuid)"
                                        method="DELETE"
                                    >
                                        <x-slot:trigger>
                                            <x-ui.button size="sm" variant="ghost" icon="x-circle">{{ __('notification::screens.providers.delete') }}</x-ui.button>
                                        </x-slot:trigger>
                                    </x-ui.confirm-dialog>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </div>

    <x-ui.card class="mt-6" :title="__('notification::screens.providers.webhook_title')">
        <p class="text-sm text-ink-muted">{{ __('notification::screens.providers.webhook_body') }}</p>
        <p class="mt-2 break-all rounded-md border border-border bg-surface-muted px-3 py-2 font-mono text-xs text-ink" dir="ltr">{{ $webhookUrl }}</p>
        <p class="mt-2 text-xs text-ink-muted">{{ __('notification::screens.providers.webhook_token_hint') }}</p>
    </x-ui.card>
@endcomponent
