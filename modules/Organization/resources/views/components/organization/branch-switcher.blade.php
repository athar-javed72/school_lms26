@php
    $branches = $chromeBranches ?? collect();
    $single = (bool) ($chromeSingleBranch ?? true);
    $active = $chromeActiveBranch ?? null;
    $all = (bool) ($chromeAllBranches ?? false);
    $currentName = $active?->name ?? $branches->first()?->name;
    $label = $all
        ? __('organization::screens.all_branches')
        : ($currentName ?: __('organization::screens.no_branch_yet'));
@endphp

<div class="flex min-w-0 items-center gap-2">
    @if ($single)
        <span class="truncate">{{ $label }}</span>
    @else
        <form method="post" action="{{ route('app.identity.context.switch') }}" class="flex min-w-0 items-center gap-2">
            @csrf
            <label for="active_branch_uuid" class="sr-only">{{ __('organization::screens.branch') }}</label>
            <select id="active_branch_uuid" name="active_branch_uuid" class="min-w-0 max-w-40 rounded-md border border-border bg-surface px-2 py-1 text-sm text-ink">
                @foreach ($branches as $branch)
                    <option value="{{ $branch->uuid }}" @selected($active && $active->id === $branch->id)>{{ $branch->name }}</option>
                @endforeach
            </select>
            <x-ui.button type="submit" size="sm" variant="secondary">{{ __('organization::screens.switch_branch') }}</x-ui.button>
        </form>
        <form method="post" action="{{ route('app.identity.context.switch') }}">
            @csrf
            <input type="hidden" name="all_branches" value="1">
            <x-ui.button type="submit" size="sm" variant="ghost">{{ __('organization::screens.all_branches') }}</x-ui.button>
        </form>
    @endif
</div>
