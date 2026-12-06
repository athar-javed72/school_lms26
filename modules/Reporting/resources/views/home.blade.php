@php
    $layout = match ($portal) {
        'platform' => 'layouts.platform',
        'guardian' => 'layouts.guardian',
        'student' => 'layouts.student',
        default => 'layouts.app',
    };
@endphp
@component($layout, ['title' => __('reporting::screens.needs_attention')])
    <p class="mb-4 text-sm text-ink-muted">
        {{ $scope_line }}
        <span aria-hidden="true"> · </span>
        <x-ui.date :value="$scope_date" />
    </p>

    @if ($portal === 'app' && $roles !== [])
        <form method="post" action="{{ route('app.reporting.view_as') }}" class="mb-6 flex flex-wrap items-end gap-3">
            @csrf
            <x-ui.field :label="__('reporting::screens.view_as')" for="dashboard_role">
                <select id="dashboard_role" name="dashboard_role" class="h-11 rounded-md border border-border-strong bg-surface px-3 text-sm">
                    @foreach ($roles as $role)
                        <option value="{{ $role }}" @selected($active_role === $role)>{{ __('reporting::roles.'.$role) }}</option>
                    @endforeach
                </select>
            </x-ui.field>
            <x-ui.button type="submit" variant="secondary">{{ __('reporting::screens.view_as') }}</x-ui.button>
        </form>
    @endif

    <div class="grid gap-4">
        @if (is_array($onboarding_steps) && $onboarding_steps !== [])
            <section class="rounded-lg border border-border bg-surface p-4">
                <h2 class="text-base font-medium text-ink">{{ __('reporting::widgets.onboarding') }}</h2>
                <ol class="mt-3 space-y-2">
                    @foreach ($onboarding_steps as $step)
                        <li class="flex flex-wrap items-center gap-2 text-sm text-ink">
                            @if (! empty($step['completed']))
                                <span>{{ $step['label'] }}</span>
                            @else
                                <a href="{{ $step['href'] }}" class="font-medium text-primary-text underline underline-offset-2">{{ $step['label'] }}</a>
                            @endif
                            <x-ui.status-pill :status="! empty($step['completed']) ? 'completed' : 'pending'" />
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        <div class="grid gap-4" x-data="reportingHome" data-widgets="{{ json_encode($widgets, JSON_THROW_ON_ERROR) }}">
            <template x-for="widget in widgets" x-bind:key="widget.key">
                <section class="rounded-lg border border-border bg-surface p-4">
                    <h2 class="text-base font-medium text-ink" x-text="widget.title"></h2>
                    <p class="mt-2 text-sm text-ink-muted" x-show="widget.loading">{{ __('reporting::screens.loading') }}</p>
                    <p class="mt-2 text-sm text-ink" x-show="!widget.loading && widget.message" x-text="widget.message"></p>
                    <ul class="mt-3 grid gap-2" x-show="widget.lines.length">
                        <template x-for="(line, index) in widget.lines" x-bind:key="widget.key + '-' + index">
                            <li class="flex items-baseline justify-between gap-3 text-sm text-ink">
                                <span x-show="line.label" x-text="line.label"></span>
                                <bdi dir="ltr" class="tabular-nums" x-text="line.value"></bdi>
                            </li>
                        </template>
                    </ul>
                    <p class="mt-2 text-sm text-ink-subtle" x-show="widget.as_of">
                        {{ __('reporting::screens.as_of') }}
                        <bdi dir="ltr" x-text="widget.as_of"></bdi>
                    </p>
                    <ul class="mt-3 grid gap-2" x-show="widget.steps.length">
                        <template x-for="step in widget.steps" x-bind:key="step.key">
                            <li class="text-sm text-ink" x-text="step.label"></li>
                        </template>
                    </ul>
                </section>
            </template>
        </div>
    </div>
@endcomponent
