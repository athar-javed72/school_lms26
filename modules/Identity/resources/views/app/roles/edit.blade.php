@component('layouts.app', ['title' => $role->localizedName()])
    <x-ui.page-header
        :title="$role->localizedName()"
        :subtitle="$role->template_version ? __('identity::screens.roles.template_version', ['version' => $role->template_version]) : null"
    >
        <x-slot:actions>
            @if ($role->is_locked)
                <x-ui.alert tone="info">{{ __('identity::screens.roles.locked_readonly') }}</x-ui.alert>
            @elseif ($role->template_slug)
                <x-ui.confirm-dialog
                    :title="__('identity::screens.roles.confirm_reset')"
                    :confirm-label="__('identity::screens.roles.reset')"
                    :action="route('app.identity.roles.reset', $role)"
                    method="POST"
                    :level="2"
                    :reason="__('identity::screens.roles.reason')"
                >
                    <x-slot:trigger>
                        <x-ui.button type="button" variant="secondary">{{ __('identity::screens.roles.reset') }}</x-ui.button>
                    </x-slot:trigger>
                    <p class="text-sm text-ink-muted">{{ __('identity::screens.roles.changes_summary') }}</p>
                </x-ui.confirm-dialog>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <form
        id="role-permissions-form"
        method="post"
        action="{{ route('app.identity.roles.update', $role) }}"
        class="space-y-6"
        @if ($role->is_locked) aria-disabled="true" @endif
    >
        @csrf
        @method('PUT')

        <section class="rounded-lg border border-border bg-surface-muted px-4 py-3" aria-label="{{ __('identity::screens.roles.legend') }}">
            <p class="mb-2 text-sm font-medium text-ink">{{ __('identity::screens.roles.legend') }}</p>
            <ul class="flex flex-wrap gap-3 text-sm text-ink-muted">
                <li class="inline-flex items-center gap-2">
                    <x-ui.badge tone="warning" :title="__('identity::screens.roles.legend_sensitive')">
                        {{ __('identity::screens.roles.sensitive_badge') }}
                    </x-ui.badge>
                    <span>{{ __('identity::screens.roles.legend_sensitive') }}</span>
                </li>
                <li class="inline-flex items-center gap-2">
                    <x-ui.badge tone="info" :title="__('identity::screens.roles.legend_org_scope')">
                        {{ __('identity::screens.roles.org_scope_badge') }}
                    </x-ui.badge>
                    <span>{{ __('identity::screens.roles.legend_org_scope') }}</span>
                </li>
            </ul>
        </section>

        @foreach ($matrix['modules'] as $module)
            <section class="rounded-lg border border-border bg-surface">
                <h2 class="border-b border-border px-4 py-2 text-sm font-semibold tracking-wide text-ink-muted">{{ $module['label'] }}</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-surface-muted text-xs text-ink-muted">
                            <tr>
                                <th class="px-4 py-2 text-start">{{ __('identity::screens.effective_permissions.permission') }}</th>
                                @foreach ($module['actions'] as $action)
                                    <th class="px-4 py-2 text-start">{{ \Modules\Identity\Support\PermissionCatalogLabels::action($action) }}</th>
                                @endforeach
                                <th class="px-4 py-2 text-start">{{ __('identity::screens.effective_permissions.visibility') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach ($module['resources'] as $resource)
                                @php
                                    $rowCells = $resource['cells'];
                                    $sample = reset($rowCells) ?: null;
                                    $rowSensitive = collect($rowCells)->contains(fn (array $cell): bool => (bool) $cell['is_sensitive']);
                                    $rowOrgScope = collect($rowCells)->contains(fn (array $cell): bool => (bool) $cell['org_scope_only']);
                                @endphp
                                @if ($sample)
                                    <tr>
                                        <td class="px-4 py-2">
                                            <span class="inline-flex flex-wrap items-center gap-1.5">
                                                <span>{{ $resource['label'] }}</span>
                                                @if ($rowSensitive)
                                                    <x-ui.badge
                                                        tone="warning"
                                                        :title="__('identity::screens.roles.legend_sensitive')"
                                                    >
                                                        {{ __('identity::screens.roles.sensitive_badge') }}
                                                    </x-ui.badge>
                                                @endif
                                                @if ($rowOrgScope)
                                                    <x-ui.badge
                                                        tone="info"
                                                        :title="__('identity::screens.roles.legend_org_scope')"
                                                    >
                                                        {{ __('identity::screens.roles.org_scope_badge') }}
                                                    </x-ui.badge>
                                                @endif
                                            </span>
                                        </td>
                                        @foreach ($module['actions'] as $action)
                                            <td class="px-4 py-2">
                                                @if (isset($rowCells[$action]))
                                                    @php $cell = $rowCells[$action]; @endphp
                                                    <input
                                                        type="checkbox"
                                                        name="permissions[{{ $cell['permission_id'] }}]"
                                                        value="{{ $cell['visibility'] }}"
                                                        aria-label="{{ __('identity::screens.roles.checkbox_aria', ['resource' => $resource['label'], 'action' => $cell['action_label']]) }}"
                                                        @checked($cell['granted'])
                                                        @disabled($role->is_locked)
                                                    />
                                                @else
                                                    <span aria-hidden="true">—</span>
                                                @endif
                                            </td>
                                        @endforeach
                                        <td class="px-4 py-2">
                                            @if ($sample['granted'])
                                                <select
                                                    name="permissions[{{ $sample['permission_id'] }}]"
                                                    class="rounded border border-border bg-surface px-2 py-1 text-xs"
                                                    aria-label="{{ __('identity::screens.effective_permissions.visibility') }}: {{ $resource['label'] }}"
                                                    @disabled($role->is_locked)
                                                >
                                                    @foreach (\Modules\Core\Enums\VisibilityLevel::cases() as $visibility)
                                                        <option value="{{ $visibility->value }}" @selected($sample['visibility'] === $visibility->value)>
                                                            {{ $visibility->label() }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            @endif
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach

        @if (! $role->is_locked)
            <div
                class="flex flex-col gap-3 border-t border-border pt-4 sm:flex-row sm:items-end sm:justify-between"
                x-data="{ confirmOpen: false }"
            >
                <x-ui.field
                    class="w-full max-w-md"
                    :label="__('identity::screens.roles.reason')"
                    :help="__('identity::screens.roles.reason_help')"
                    :error="isset($errors) ? $errors->first('reason') : null"
                    :required="true"
                    for="role-permissions-reason"
                >
                    <x-ui.input
                        id="role-permissions-reason"
                        name="reason"
                        :value="old('reason')"
                        required
                        minlength="10"
                        maxlength="500"
                        :invalid="isset($errors) && $errors->has('reason')"
                    />
                </x-ui.field>

                <div class="flex flex-col items-stretch gap-2 sm:items-end">
                    <p class="text-sm text-ink-muted">{{ __('identity::screens.roles.users_affected', ['count' => $matrix['users_affected']]) }}</p>
                    <x-ui.button type="button" variant="primary" x-on:click="confirmOpen = true">
                        {{ __('identity::screens.roles.save') }}
                    </x-ui.button>
                </div>

                <div
                    x-show="confirmOpen"
                    x-cloak
                    class="fixed inset-0 z-60 flex items-end justify-center p-0 sm:items-center sm:p-4"
                    role="alertdialog"
                    aria-modal="true"
                    aria-label="{{ __('identity::screens.roles.confirm_save') }}"
                >
                    <div class="fixed inset-0 bg-overlay" x-on:click="confirmOpen = false" aria-hidden="true"></div>
                    <div class="relative z-10 w-full border border-border bg-surface shadow-lg sm:max-w-[560px] sm:rounded-xl">
                        <header class="flex items-center justify-between gap-4 border-b border-border px-4 py-3 sm:px-6">
                            <h2 class="text-lg font-semibold text-ink">{{ __('identity::screens.roles.confirm_save') }}</h2>
                            <button
                                type="button"
                                x-on:click="confirmOpen = false"
                                class="inline-flex size-10 items-center justify-center rounded-md text-ink-muted hover:bg-surface-muted hover:text-ink"
                                aria-label="{{ __('ui.close') }}"
                            >
                                <x-ui.icon name="x" size="size-5" />
                            </button>
                        </header>
                        <div class="space-y-3 px-4 py-4 sm:px-6">
                            <p class="text-sm text-ink-muted">{{ __('identity::screens.roles.changes_summary') }}</p>
                            <p class="text-sm font-medium text-ink">{{ __('identity::screens.roles.users_affected', ['count' => $matrix['users_affected']]) }}</p>
                            <p class="text-xs text-ink-muted">{{ __('identity::screens.roles.sensitive_note') }}</p>
                        </div>
                        <footer class="flex flex-wrap items-center justify-end gap-3 border-t border-border bg-surface-muted px-4 py-3 sm:px-6 sm:rounded-b-xl">
                            <x-ui.button variant="secondary" type="button" x-on:click="confirmOpen = false">
                                {{ __('ui.cancel') }}
                            </x-ui.button>
                            <x-ui.button variant="primary" type="submit">
                                {{ __('identity::screens.roles.save') }}
                            </x-ui.button>
                        </footer>
                    </div>
                </div>
            </div>
        @endif
    </form>
@endcomponent
