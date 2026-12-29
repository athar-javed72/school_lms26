@component('layouts.app', ['title' => __('academic::screens.activate.title')])
    <x-ui.page-header
        :title="__('academic::screens.activate.title')"
        :subtitle="$session->name.' · '.$session->track->label()"
    >
        <x-slot:actions>
            <x-ui.button :href="route('app.academic.sessions.index')" variant="secondary">
                {{ __('ui.go_back') }}
            </x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($errors->any())
        <x-ui.alert tone="danger" class="mb-4">{{ $errors->first() }}</x-ui.alert>
    @endif

    <div class="grid max-w-2xl gap-4">
        <x-ui.card>
            <h2 class="mb-3 text-base font-semibold text-ink">{{ __('academic::screens.activate.preconditions_heading') }}</h2>
            <ul class="space-y-3">
                @foreach ($checks as $check)
                    <li class="flex items-start gap-3 rounded-md border border-border bg-surface-muted p-3">
                        <x-ui.icon
                            :name="$check['passed'] ? 'check-circle' : 'x-circle'"
                            :class="$check['passed'] ? 'text-success-text shrink-0 mt-0.5' : 'text-danger-text shrink-0 mt-0.5'"
                        />
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-ink">
                                {{ __('academic::screens.activate.check_labels.'.$check['key']) }}
                            </p>
                            <p class="mt-0.5 text-sm text-ink-muted">{{ $check['message'] }}</p>
                        </div>
                        <x-ui.badge :tone="$check['passed'] ? 'success' : 'danger'">
                            {{ $check['passed'] ? __('academic::screens.activate.passed') : __('academic::screens.activate.blocked') }}
                        </x-ui.badge>
                    </li>
                @endforeach
            </ul>
        </x-ui.card>

        <x-ui.card>
            <form method="post" action="{{ route('app.academic.sessions.activate.store', $session) }}" class="space-y-4">
                @csrf

                <label class="flex items-start gap-2 text-sm text-ink">
                    <input type="checkbox" name="override_start_date" value="1" class="mt-1" @checked(old('override_start_date'))>
                    <span>{{ __('academic::screens.activate.override_start_date') }}</span>
                </label>

                <x-ui.field :label="__('ui.reason')" for="activate_reason">
                    <textarea
                        id="activate_reason"
                        name="reason"
                        rows="3"
                        class="w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink"
                    >{{ old('reason') }}</textarea>
                </x-ui.field>

                @if (! $canOverrideStartDate)
                    <x-ui.alert tone="warning">
                        {{ __('academic::screens.activate.cannot_activate_yet') }}
                    </x-ui.alert>
                @endif

                <div class="flex flex-wrap items-center justify-end gap-3 border-t border-border pt-4">
                    <x-ui.button :href="route('app.academic.sessions.index')" variant="secondary">
                        {{ __('ui.cancel') }}
                    </x-ui.button>
                    <x-ui.button
                        type="submit"
                        variant="primary"
                        icon="check-circle"
                        :disabled="! $allPassed && ! $canOverrideStartDate"
                    >
                        {{ __('academic::screens.sessions.activate_action') }}
                    </x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
@endcomponent
