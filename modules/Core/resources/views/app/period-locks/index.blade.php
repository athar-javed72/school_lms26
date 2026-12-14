@component('layouts.app', ['title' => __('core::screens.period_locks.title')])
    <x-ui.page-header :title="__('core::screens.period_locks.title')" />

    <form method="post" action="{{ route('app.core.period_locks.store') }}" class="mb-8 grid max-w-xl gap-4">
        @csrf
        <x-ui.field :label="__('core::screens.period_locks.module')" for="module" required>
            <select id="module" name="module" class="h-11 w-full rounded-md border border-border-strong bg-surface px-3 text-sm" required>
                @foreach ($modules as $module)
                    <option value="{{ $module->value }}">{{ $module->label() }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('core::screens.period_locks.start')" for="period_start" required>
            <x-ui.input id="period_start" name="period_start" type="date" :value="old('period_start')" required />
        </x-ui.field>
        <x-ui.field :label="__('core::screens.period_locks.end')" for="period_end" required>
            <x-ui.input id="period_end" name="period_end" type="date" :value="old('period_end')" required />
        </x-ui.field>
        <x-ui.field :label="__('settings::screens.reason')" for="reason">
            <x-ui.input id="reason" name="reason" :value="old('reason')" />
        </x-ui.field>
        <x-ui.button type="submit">{{ __('core::screens.period_locks.lock') }}</x-ui.button>
    </form>

    <section class="mb-6">
        <h2 class="mb-2 text-base font-medium text-ink">{{ __('core::screens.period_locks.open_items') }}</h2>
        <x-ui.empty-state :title="__('core::screens.period_locks.open_items_empty')" />
    </section>

    @if ($locks->isEmpty())
        <x-ui.empty-state :title="__('core::screens.period_locks.empty')" />
    @else
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <th class="px-3 py-2 text-start">{{ __('core::screens.period_locks.module') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('core::screens.period_locks.start') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('core::screens.period_locks.end') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('core::screens.period_locks.status') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('core::screens.period_locks.actions') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($locks as $lock)
                <tr>
                    <td>{{ $lock->module->label() }}</td>
                    <td><x-ui.date :value="$lock->period_start" /></td>
                    <td><x-ui.date :value="$lock->period_end" /></td>
                    <td>{{ $lock->status->label() }}</td>
                    <td>
                        @if ($lock->status->value === 'locked')
                            <x-ui.modal :title="__('core::screens.period_locks.unlock_modal_title')">
                                <x-slot:trigger>
                                    <x-ui.button type="button" size="sm" variant="secondary">
                                        {{ __('core::screens.period_locks.request_unlock') }}
                                    </x-ui.button>
                                </x-slot:trigger>
                                <form method="post" action="{{ route('app.approval.period_unlock_requests.store') }}" class="grid gap-4">
                                    @csrf
                                    <input type="hidden" name="period_lock_uuid" value="{{ $lock->uuid }}">
                                    <x-ui.field :label="__('core::screens.period_locks.duration_days')" for="duration_days_{{ $lock->uuid }}" required>
                                        <x-ui.input id="duration_days_{{ $lock->uuid }}" name="duration_days" type="number" min="1" max="14" value="1" required />
                                    </x-ui.field>
                                    <x-ui.field :label="__('core::screens.period_locks.unlock_reason')" for="unlock_reason_{{ $lock->uuid }}" required>
                                        <textarea id="unlock_reason_{{ $lock->uuid }}" name="reason" class="min-h-24 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm" required></textarea>
                                    </x-ui.field>
                                    <x-ui.button type="submit">{{ __('core::screens.period_locks.submit_unlock') }}</x-ui.button>
                                </form>
                            </x-ui.modal>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
@endcomponent
