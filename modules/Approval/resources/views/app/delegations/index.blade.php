@component('layouts.app', ['title' => __('approval::screens.delegations.title')])
    <x-ui.page-header :title="__('approval::screens.delegations.title')" />

    <form method="post" action="{{ route('app.approval.delegations.store') }}" class="mb-8 grid max-w-xl gap-4">
        @csrf
        <x-ui.field :label="__('approval::screens.delegations.delegate')" for="delegate_user_id" required>
            <x-ui.input id="delegate_user_id" name="delegate_user_id" type="number" required />
        </x-ui.field>
        <x-ui.field :label="__('approval::screens.delegations.starts')" for="starts_on" required>
            <x-ui.input id="starts_on" name="starts_on" type="date" required />
        </x-ui.field>
        <x-ui.field :label="__('approval::screens.delegations.ends')" for="ends_on" required>
            <x-ui.input id="ends_on" name="ends_on" type="date" required />
        </x-ui.field>
        <x-ui.field :label="__('approval::screens.delegations.reason')" for="reason" required>
            <x-ui.input id="reason" name="reason" required />
        </x-ui.field>
        <x-ui.button type="submit">{{ __('approval::screens.delegations.create') }}</x-ui.button>
    </form>

    @if ($delegations->isEmpty())
        <x-ui.empty-state :title="__('approval::screens.delegations.empty')" />
    @else
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <th class="px-3 py-2 text-start">{{ __('approval::screens.delegations.delegator') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('approval::screens.delegations.delegate') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('approval::screens.delegations.starts') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('approval::screens.delegations.ends') }}</th>
                    <th class="px-3 py-2 text-start"></th>
                </tr>
            </x-slot:head>
            @foreach ($delegations as $delegation)
                <tr>
                    <td>{{ $delegation->delegator?->name }}</td>
                    <td>{{ $delegation->delegate?->name }}</td>
                    <td><x-ui.date :value="$delegation->starts_on" /></td>
                    <td><x-ui.date :value="$delegation->ends_on" /></td>
                    <td>
                        @if ($delegation->revoked_at === null)
                            <form method="post" action="{{ route('app.approval.delegations.destroy', $delegation->uuid) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" size="sm" variant="ghost">{{ __('approval::screens.delegations.revoke') }}</x-ui.button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <div class="mt-4">{{ $delegations->links() }}</div>
    @endif
@endcomponent
