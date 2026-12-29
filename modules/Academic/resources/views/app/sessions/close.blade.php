@component('layouts.app', ['title' => __('academic::screens.close_checklist.title')])
    <x-ui.page-header
        :title="__('academic::screens.close_checklist.title')"
        :subtitle="$session->name"
    >
        <x-slot:actions>
            <x-ui.button :href="route('app.academic.sessions.index', $session->institution ? ['institution' => $session->institution->uuid] : [])" variant="secondary">
                {{ __('ui.go_back') }}
            </x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($errors->any())
        <x-ui.alert tone="danger" class="mb-4">{{ $errors->first() }}</x-ui.alert>
    @endif

    @if (! $isClosing)
        <x-ui.alert tone="warning" class="mb-4">
            {{ __('academic::errors.session_not_closing') }}
        </x-ui.alert>
    @endif

    <x-ui.card class="max-w-3xl">
        <div class="space-y-5">
        <div>
            <h2 class="text-base font-semibold text-ink">{{ __('academic::screens.close_checklist.checks_heading') }}</h2>
            <p class="mt-1 text-sm text-ink-muted">{{ __('academic::screens.close_checklist.checks_subtitle') }}</p>
        </div>

        @if ($registeredCount === 0)
            <x-ui.alert tone="info">
                {{ __('academic::screens.close_checklist.no_checks_yet') }}
            </x-ui.alert>
        @else
            <ul class="divide-y divide-border rounded-lg border border-border">
                @foreach ($results as $result)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                        <div class="space-y-0.5">
                            <p class="font-medium text-ink">{{ $result->message }}</p>
                            @if ($result->link)
                                <a href="{{ $result->link }}" class="text-xs font-medium text-primary-text underline-offset-2 hover:underline">
                                    {{ __('academic::screens.close_checklist.open_link') }}
                                </a>
                            @endif
                        </div>
                        <x-ui.status-pill :status="$result->passed ? 'completed' : 'failed'" :label="$result->passed ? __('academic::screens.activate.passed') : __('academic::screens.activate.blocked')" />
                    </li>
                @endforeach
            </ul>
        @endif

        <div class="border-t border-border pt-4">
            @if ($canClose)
                <x-ui.confirm-dialog
                    :level="3"
                    :title="__('academic::screens.sessions.close_confirm_title')"
                    :description="__('academic::screens.sessions.close_confirm_body', ['name' => $session->name])"
                    :confirmText="$session->name"
                    confirmName="confirm_name"
                    :confirmLabel="__('academic::screens.sessions.close_action')"
                    :action="route('app.academic.sessions.close.store', $session)"
                    method="POST"
                >
                    <x-slot:trigger>
                        <x-ui.button type="button" variant="danger" icon="lock">
                            {{ __('academic::screens.sessions.close_action') }}
                        </x-ui.button>
                    </x-slot:trigger>
                </x-ui.confirm-dialog>
            @else
                <div class="flex flex-wrap items-center gap-3">
                    <x-ui.button type="button" variant="danger" icon="lock" disabled>
                        {{ __('academic::screens.sessions.close_action') }}
                    </x-ui.button>
                    <span class="text-sm text-ink-muted">
                        {{ $isClosing ? __('academic::screens.close_checklist.blocked_reason') : __('academic::errors.session_not_closing') }}
                    </span>
                </div>
            @endif
        </div>
        </div>
    </x-ui.card>
@endcomponent
