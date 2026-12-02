@component('layouts.app', ['title' => $role->localizedName()])
    <x-ui.page-header
        :title="$role->localizedName()"
        :subtitle="$role->template_version ? __('identity::screens.roles.template_version', ['version' => $role->template_version]) : null"
    >
        <x-slot:actions>
            @if (! $role->is_locked)
                <x-ui.confirm-dialog
                    :title="__('identity::screens.roles.confirm_save')"
                    :confirm-label="__('identity::screens.roles.save')"
                    :level="2"
                >
                    <x-slot:trigger>
                        <x-ui.button type="button" variant="primary">{{ __('identity::screens.roles.save') }}</x-ui.button>
                    </x-slot:trigger>
                    <p class="text-sm text-ink-muted">{{ __('identity::screens.roles.changes_summary') }}</p>
                    <p class="text-sm font-medium text-ink">{{ __('identity::screens.roles.users_affected', ['count' => $matrix['users_affected']]) }}</p>
                    <p class="text-xs text-ink-muted">{{ __('identity::screens.roles.sensitive_note') }}</p>
                </x-ui.confirm-dialog>
            @else
                <x-ui.alert tone="info">{{ __('identity::screens.roles.locked_readonly') }}</x-ui.alert>
            @endif
            @if ($role->template_slug)
                <form method="post" action="{{ route('app.identity.roles.reset', $role) }}" class="inline">
                    @csrf
                    <x-ui.field :label="__('ui.reason')"><x-ui.input name="reason" required class="mb-2" /></x-ui.field>
                    <x-ui.button type="submit" variant="secondary">{{ __('identity::screens.roles.reset') }}</x-ui.button>
                </form>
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
        <x-ui.field :label="__('ui.reason')">
            <x-ui.input name="reason" :disabled="$role->is_locked" required />
        </x-ui.field>

        @foreach ($matrix['modules'] as $moduleKey => $module)
            <section class="rounded-lg border border-border bg-surface">
                <h2 class="border-b border-border px-4 py-2 text-sm font-semibold uppercase tracking-wide text-ink-muted">{{ $moduleKey }}</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-surface-muted text-xs text-ink-muted">
                            <tr>
                                <th class="px-4 py-2 text-start">{{ __('identity::screens.effective_permissions.permission') }}</th>
                                <th class="px-4 py-2 text-start">view</th>
                                <th class="px-4 py-2 text-start">create</th>
                                <th class="px-4 py-2 text-start">update</th>
                                <th class="px-4 py-2 text-start">{{ __('identity::screens.effective_permissions.visibility') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach ($module['resources'] as $resource)
                                @php
                                    $rowCells = $resource['cells'];
                                    $sample = reset($rowCells) ?: null;
                                @endphp
                                @if ($sample)
                                    <tr>
                                        <td class="px-4 py-2">
                                            {{ $resource['label'] }}
                                            @if ($sample['is_sensitive'])
                                                <span class="ms-1 text-xs text-warning">S</span>
                                            @endif
                                            @if ($sample['org_scope_only'])
                                                <span class="ms-1 text-xs text-ink-muted">†</span>
                                            @endif
                                        </td>
                                        @foreach (['view', 'create', 'update', 'manage'] as $action)
                                            <td class="px-4 py-2">
                                                @if (isset($rowCells[$action]))
                                                    @php $cell = $rowCells[$action]; @endphp
                                                    <input
                                                        type="checkbox"
                                                        name="permissions[{{ $cell['permission_id'] }}]"
                                                        value="{{ $cell['visibility'] }}"
                                                        @checked($cell['granted'])
                                                        @disabled($role->is_locked)
                                                    />
                                                @else
                                                    —
                                                @endif
                                            </td>
                                        @endforeach
                                        <td class="px-4 py-2">
                                            @if ($sample['granted'])
                                                <select
                                                    name="permissions[{{ $sample['permission_id'] }}]"
                                                    class="rounded border border-border bg-surface px-2 py-1 text-xs"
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
            <x-ui.button type="submit" variant="primary">{{ __('identity::screens.roles.save') }}</x-ui.button>
        @endif
    </form>
@endcomponent