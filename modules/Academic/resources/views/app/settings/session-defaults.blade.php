@php
    $defaultsMatrix = \Modules\Academic\Services\SessionDefaultsResolver::defaultMatrix();
    $currentMatrix = is_array($resolved->value) ? array_replace($defaultsMatrix, $resolved->value) : $defaultsMatrix;
    $oldSettings = old('settings');
    $oldMatrix = is_array($oldSettings) && isset($oldSettings[$definition->key]) && is_array($oldSettings[$definition->key])
        ? $oldSettings[$definition->key]
        : null;
    if (is_array($oldMatrix)) {
        $currentMatrix = array_replace($currentMatrix, $oldMatrix);
    }
    $profiles = \Modules\Academic\Services\SessionDefaultsValidator::PROFILES;
    $dateFields = \Modules\Academic\Services\SessionDefaultsValidator::DATE_FIELDS;
    $weekdays = \Modules\Academic\Services\SessionDefaultsValidator::WEEKDAYS;
@endphp

<div class="mt-3 space-y-5">
    @foreach ($profiles as $profile)
        @php
            $profileData = is_array($currentMatrix[$profile] ?? null) ? $currentMatrix[$profile] : $defaultsMatrix[$profile];
            $workingDays = is_array($profileData['working_days'] ?? null) ? $profileData['working_days'] : $defaultsMatrix[$profile]['working_days'];
        @endphp
        <section class="rounded-lg border border-border bg-surface-muted p-4 space-y-4">
            <h3 class="text-sm font-semibold text-ink">{{ __('academic::settings.profiles.'.$profile) }}</h3>

            <div class="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($dateFields as $field)
                    @php
                        $dayId = 'sd-'.$profile.'-'.$field.'-day';
                        $monthId = 'sd-'.$profile.'-'.$field.'-month';
                        $dayValue = (int) ($profileData[$field.'_day'] ?? $defaultsMatrix[$profile][$field.'_day']);
                        $monthValue = (int) ($profileData[$field.'_month'] ?? $defaultsMatrix[$profile][$field.'_month']);
                    @endphp
                    <div class="rounded-md border border-border bg-surface p-3 space-y-2">
                        <p class="text-xs font-semibold text-ink-muted">{{ __('academic::settings.dates.'.$field) }}</p>
                        <div class="grid grid-cols-2 gap-2">
                            <x-ui.field :label="__('academic::settings.day')" :for="$dayId">
                                <select
                                    id="{{ $dayId }}"
                                    name="{{ $input }}[{{ $profile }}][{{ $field }}_day]"
                                    class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-2 py-1.5 text-sm text-ink"
                                >
                                    @for ($day = 1; $day <= 31; $day++)
                                        <option value="{{ $day }}" @selected($dayValue === $day)>{{ $day }}</option>
                                    @endfor
                                </select>
                            </x-ui.field>
                            <x-ui.field :label="__('academic::settings.month')" :for="$monthId">
                                <select
                                    id="{{ $monthId }}"
                                    name="{{ $input }}[{{ $profile }}][{{ $field }}_month]"
                                    class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-2 py-1.5 text-sm text-ink"
                                >
                                    @for ($month = 1; $month <= 12; $month++)
                                        <option value="{{ $month }}" @selected($monthValue === $month)>{{ __('academic::settings.months.'.$month) }}</option>
                                    @endfor
                                </select>
                            </x-ui.field>
                        </div>
                    </div>
                @endforeach
            </div>

            <fieldset class="rounded-md border border-border bg-surface p-3">
                <legend class="px-1 text-xs font-semibold text-ink-muted">{{ __('academic::settings.working_days') }}</legend>
                <div class="mt-2 flex flex-wrap gap-x-4 gap-y-2">
                    @foreach ($weekdays as $dayCode)
                        @php $checkboxId = 'sd-'.$profile.'-wd-'.$dayCode; @endphp
                        <label for="{{ $checkboxId }}" class="inline-flex min-h-11 items-center gap-2 text-sm text-ink">
                            <input
                                id="{{ $checkboxId }}"
                                type="checkbox"
                                name="{{ $input }}[{{ $profile }}][working_days][]"
                                value="{{ $dayCode }}"
                                @checked(in_array($dayCode, $workingDays, true))
                            >
                            <span>{{ __('academic::settings.weekdays.'.$dayCode) }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        </section>
    @endforeach
</div>
