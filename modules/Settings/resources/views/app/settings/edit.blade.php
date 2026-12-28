@component('layouts.app', ['title' => __('settings::screens.categories.'.$category)])
    <x-ui.page-header :title="__('settings::screens.categories.'.$category)" :subtitle="$scope['label']" />

    @if ($fields === [])
        <x-ui.empty-state :title="__('settings::screens.empty')" />
    @else
        <form method="post" action="{{ route('app.settings.settings.update', ['category' => $category] + $scope['query']) }}" class="grid max-w-2xl gap-5">
            @csrf
            @method('PUT')
            @foreach ($fields as $field)
                @php
                    $definition = $field['definition'];
                    $resolved = $field['resolved'];
                    $input = 'settings['.$definition->key.']';
                @endphp
                <fieldset class="rounded-lg border border-border bg-surface p-4">
                    <x-ui.field :label="__($definition->labelKey)" :for="'setting-'.str_replace('.', '-', $definition->key)">
                        @if ($definition->type->value === 'bool')
                            <label class="flex items-center gap-2 text-sm">
                                <input type="hidden" name="{{ $input }}" value="0">
                                <input type="checkbox" name="{{ $input }}" value="1" @checked(old('settings.'.$definition->key, $resolved->value))>
                                <span>{{ __('settings::screens.options.yes') }}</span>
                            </label>
                        @elseif ($definition->type->value === 'enum')
                            <select id="setting-{{ str_replace('.', '-', $definition->key) }}" name="{{ $input }}" class="h-11 w-full rounded-md border border-border-strong bg-surface px-3 text-sm">
                                @foreach ($definition->options as $option)
                                    <option value="{{ $option }}" @selected((string) old('settings.'.$definition->key, $resolved->value) === (string) $option)>
                                        {{ __('settings::screens.options.'.$option) !== 'settings::screens.options.'.$option ? __('settings::screens.options.'.$option) : $option }}
                                    </option>
                                @endforeach
                            </select>
                        @elseif ($definition->type->value === 'json')
                            @php
                                $jsonDefault = is_array($resolved->value)
                                    ? json_encode($resolved->value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                                    : (string) $resolved->value;
                                $jsonValue = old('settings.'.$definition->key, $jsonDefault);
                                if (is_array($jsonValue)) {
                                    $jsonValue = json_encode($jsonValue, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                                }
                            @endphp
                            <textarea
                                id="setting-{{ str_replace('.', '-', $definition->key) }}"
                                name="{{ $input }}"
                                rows="12"
                                dir="ltr"
                                class="w-full rounded-md border border-border-strong bg-surface px-3 py-2 font-mono text-xs text-ink"
                            >{{ (string) $jsonValue }}</textarea>
                        @elseif ($definition->type->value === 'string')
                            <x-ui.input
                                :id="'setting-'.str_replace('.', '-', $definition->key)"
                                :name="$input"
                                :value="old('settings.'.$definition->key, $resolved->value)"
                                type="text"
                            />
                        @else
                            <x-ui.input
                                :id="'setting-'.str_replace('.', '-', $definition->key)"
                                :name="$input"
                                :value="old('settings.'.$definition->key, $resolved->value)"
                                type="number"
                            />
                        @endif
                    </x-ui.field>
                    <p class="mt-2 text-sm text-ink-muted">{{ __($definition->helpKey) }}</p>
                    <p class="mt-2 text-sm">
                        {{ __('settings::screens.source') }}:
                        {{ __('settings::screens.sources.'.$resolved->source) }}
                        @if ($resolved->overridden)
                            <span class="ms-2 inline-flex items-center gap-1 rounded-full bg-accent-tint px-2 py-0.5 text-accent-on-tint">
                                <x-ui.icon name="check" size="size-4" />
                                {{ __('settings::screens.overridden') }}
                            </span>
                        @endif
                    </p>
                    @if ($resolved->overridden)
                        <label class="mt-2 flex items-center gap-2 text-sm">
                            <input type="checkbox" name="reset[]" value="{{ $definition->key }}">
                            <span>{{ __('settings::screens.use_inherited') }}</span>
                        </label>
                    @endif
                </fieldset>
            @endforeach
            <x-ui.field :label="__('settings::screens.reason')" for="reason">
                <x-ui.input id="reason" name="reason" :value="old('reason')" />
            </x-ui.field>
            <x-ui.button type="submit">{{ __('settings::screens.save') }}</x-ui.button>
        </form>
    @endif
@endcomponent
