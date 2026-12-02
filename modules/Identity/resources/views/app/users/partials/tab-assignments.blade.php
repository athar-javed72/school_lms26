<x-ui.table :caption="__('identity::screens.users.tabs.assignments')">
    <x-slot:head>
        <tr>
            <th class="px-4 py-3 text-start">{{ __('identity::screens.role_assignments.fields.role') }}</th>
            <th class="px-4 py-3 text-start">{{ __('identity::screens.role_assignments.fields.scope_type') }}</th>
            <th class="px-4 py-3 text-start">{{ __('identity::screens.role_assignments.fields.starts_on') }}</th>
            <th class="px-4 py-3 text-end">{{ __('ui.actions') }}</th>
        </tr>
    </x-slot:head>
    @forelse ($user->roleAssignments as $assignment)
        <tr>
            <td>{{ $assignment->role?->localizedName() ?? '—' }}</td>
            <td>{{ $assignment->scope_type->label() }}</td>
            <td>{{ $assignment->starts_on->format('d M Y') }}</td>
            <td class="text-end">
                @if ($assignment->ends_on === null)
                    <form method="post" action="{{ route('app.identity.role_assignments.destroy', $assignment) }}" class="inline">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="reason" value="Revoked from user detail" />
                        <x-ui.button type="submit" size="sm" variant="ghost">{{ __('identity::screens.role_assignments.revoked') }}</x-ui.button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="4" class="px-4 py-6 text-ink-muted">{{ __('ui.not_set') }}</td></tr>
    @endforelse
</x-ui.table>