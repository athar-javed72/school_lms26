@component('layouts.platform', ['title' => __('platform::screens.plans.edit')])
    <x-ui.page-header :title="__('platform::screens.plans.edit')" />
    <form method="post" action="{{ route('platform.platform.plans.update', $plan) }}" class="grid max-w-xl gap-4">
        @csrf
        @method('PUT')
        <x-ui.field :label="__('platform::screens.plans.name')" for="name" required>
            <x-ui.input name="name" id="name" :value="$plan->name" required />
        </x-ui.field>
        <x-ui.field :label="__('platform::screens.plans.description')" for="description">
            <textarea name="description" id="description" rows="3" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">{{ $plan->description }}</textarea>
        </x-ui.field>
        <x-ui.field :label="__('platform::screens.plans.students')" for="max_active_students">
            <x-ui.input name="max_active_students" id="max_active_students" type="number" :value="$plan->max_active_students" />
        </x-ui.field>
        <x-ui.field :label="__('platform::screens.plans.branches')" for="max_branches">
            <x-ui.input name="max_branches" id="max_branches" type="number" :value="$plan->max_branches" />
        </x-ui.field>
        <x-ui.field :label="__('platform::screens.plans.storage')" for="storage_gb">
            <x-ui.input name="storage_gb" id="storage_gb" type="number" :value="$plan->storage_gb" />
        </x-ui.field>
        <x-ui.field :label="__('platform::screens.plans.sms')" for="sms_credits_monthly">
            <x-ui.input name="sms_credits_monthly" id="sms_credits_monthly" type="number" :value="$plan->sms_credits_monthly" />
        </x-ui.field>
        <x-ui.field :label="__('platform::screens.plans.public')" for="is_public" required>
            <select name="is_public" id="is_public" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                <option value="1" @selected($plan->is_public)>{{ __('ui.yes') }}</option>
                <option value="0" @selected(! $plan->is_public)>{{ __('ui.no') }}</option>
            </select>
        </x-ui.field>
        <x-ui.field :label="__('platform::screens.plans.active')" for="is_active" required>
            <select name="is_active" id="is_active" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                <option value="1" @selected($plan->is_active)>{{ __('ui.yes') }}</option>
                <option value="0" @selected(! $plan->is_active)>{{ __('ui.no') }}</option>
            </select>
        </x-ui.field>
        <fieldset class="grid gap-2">
            <legend class="text-sm font-medium">{{ __('platform::screens.plans.modules') }}</legend>
            @php $selected = $plan->modules->pluck('module_key')->all(); @endphp
            @foreach ($modules as $module)
                <label class="flex items-center gap-2 text-sm" for="module_{{ $module }}">
                    <input type="checkbox" name="modules[]" id="module_{{ $module }}" value="{{ $module }}" @checked(in_array($module, $selected, true))>
                    <span>{{ $module }}</span>
                </label>
            @endforeach
        </fieldset>
        <x-ui.button type="submit">{{ __('organization::screens.save') }}</x-ui.button>
    </form>
@endcomponent
