@php
    $totalSteps = $approvalRequest->steps->where('status', '!=', 'skipped')->count();
    $current = $approvalRequest->current_step_order;
@endphp

@component('layouts.app', ['title' => $approvalRequest->title])
    <x-ui.page-header
        :title="$approvalRequest->title"
        :description="$approvalRequest->request_no"
    >
        <x-slot:actions>
            @if ($approvalRequest->status->value === 'pending')
                <x-ui.badge tone="warning">
                    {{ __('approval::screens.requests.waiting_step', ['current' => $current ?? 0, 'total' => $totalSteps]) }}
                </x-ui.badge>
            @else
                <x-ui.status-pill :label="$approvalRequest->status->label()" />
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="space-y-4" aria-labelledby="request-heading">
            <h2 id="request-heading" class="text-base font-semibold text-ink">{{ __('approval::screens.requests.request') }}</h2>
            <dl class="grid gap-3 text-sm">
                <div>
                    <dt class="text-ink-muted">{{ __('approval::screens.requests.type') }}</dt>
                    <dd>{{ $approvalRequest->request_type }}</dd>
                </div>
                @if (! empty($summary['module']))
                    <div>
                        <dt class="text-ink-muted">{{ __('approval::screens.requests.module') }}</dt>
                        <dd>{{ $summary['module'] }}</dd>
                    </div>
                @endif
                @if (! empty($summary['period_start']))
                    <div>
                        <dt class="text-ink-muted">{{ __('approval::screens.requests.period') }}</dt>
                        <dd><bdi dir="ltr">{{ $summary['period_start'] }} — {{ $summary['period_end'] ?? '' }}</bdi></dd>
                    </div>
                @endif
                @if (! empty($summary['duration_days']))
                    <div>
                        <dt class="text-ink-muted">{{ __('approval::screens.requests.duration') }}</dt>
                        <dd><bdi dir="ltr">{{ $summary['duration_days'] }}</bdi></dd>
                    </div>
                @endif
                @if (! empty($summary['reason']))
                    <div>
                        <dt class="text-ink-muted">{{ __('approval::screens.requests.reason') }}</dt>
                        <dd>{{ $summary['reason'] }}</dd>
                    </div>
                @endif
                <div>
                    <dt class="text-ink-muted">{{ __('approval::screens.inbox.requester') }}</dt>
                    <dd>{{ $approvalRequest->requester?->name }}</dd>
                </div>
            </dl>
        </section>

        <section class="space-y-6">
            <div aria-labelledby="steps-heading">
                <h2 id="steps-heading" class="mb-3 text-base font-semibold text-ink">{{ __('approval::screens.requests.steps') }}</h2>
                <ol class="space-y-2">
                    @foreach ($approvalRequest->steps as $step)
                        <li class="flex items-start justify-between gap-3 text-sm">
                            <span>
                                <bdi dir="ltr">{{ $step->step_order }}.</bdi>
                                {{ $step->name }}
                                <span class="text-ink-muted">({{ $step->status->label() }})</span>
                            </span>
                        </li>
                    @endforeach
                </ol>
            </div>

            <div aria-labelledby="history-heading">
                <h2 id="history-heading" class="mb-3 text-base font-semibold text-ink">{{ __('approval::screens.requests.history') }}</h2>
                <x-approval.timeline :actions="$approvalRequest->actions" />
            </div>
        </section>
    </div>

    @if ($approvalRequest->status->value === 'pending')
        <section class="mt-8 border-t border-border pt-6" aria-label="{{ __('approval::screens.requests.comment') }}">
            @if ($sodRule)
                <x-ui.alert tone="warning">
                    {{ __('approval::screens.requests.sod_notice', ['rule' => $sodRule]) }}
                </x-ui.alert>
            @else
                <form method="post" action="{{ route('app.approval.requests.decide', $approvalRequest->uuid) }}" class="grid gap-4">
                    @csrf
                    <x-ui.field :label="__('approval::screens.requests.comment')" for="comment">
                        <textarea id="comment" name="comment" class="min-h-24 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm">{{ old('comment') }}</textarea>
                    </x-ui.field>
                    <div class="flex flex-wrap gap-3">
                        <x-ui.button type="submit" name="decision" value="returned" variant="secondary">{{ __('approval::screens.requests.return') }}</x-ui.button>
                        <x-ui.button type="submit" name="decision" value="rejected" variant="danger">{{ __('approval::screens.requests.reject') }}</x-ui.button>
                        <x-ui.button type="submit" name="decision" value="approved">{{ __('approval::screens.requests.approve') }}</x-ui.button>
                    </div>
                </form>
            @endif
        </section>
    @endif

    @if ($approvalRequest->status->value === 'returned' && (int) auth()->id() === (int) $approvalRequest->requester_user_id)
        <form method="post" action="{{ route('app.approval.requests.resubmit', $approvalRequest->uuid) }}" class="mt-6">
            @csrf
            <x-ui.button type="submit">{{ __('approval::screens.requests.resubmit') }}</x-ui.button>
        </form>
    @endif

    @can('withdraw', $approvalRequest)
        <form method="post" action="{{ route('app.approval.requests.withdraw', $approvalRequest->uuid) }}" class="mt-4">
            @csrf
            <x-ui.button type="submit" variant="ghost">{{ __('approval::screens.requests.withdraw') }}</x-ui.button>
        </form>
    @endcan
@endcomponent
