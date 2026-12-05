@component('layouts.app', ['title' => __('organization::screens.rooms.title')])
    <x-ui.page-header :title="__('organization::screens.rooms.title')" />
    <form method="post" action="{{ route('app.organization.rooms.store') }}" class="mb-8 grid max-w-xl gap-4">
        @csrf
        <x-ui.field :label="__('organization::screens.rooms.branch')" for="branch_uuid" required>
            <select name="branch_uuid" id="branch_uuid" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required>
                @foreach ($branches as $branch)
                    <option value="{{ $branch->uuid }}">{{ $branch->name }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.rooms.name')" for="name" required>
            <x-ui.input name="name" id="name" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.rooms.code')" for="code" required>
            <x-ui.input name="code" id="code" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.rooms.type')" for="type" required>
            <select name="type" id="type" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                @foreach (\Modules\Organization\Enums\RoomType::cases() as $type)
                    <option value="{{ $type->value }}">{{ $type->label() }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.rooms.capacity')" for="capacity" required>
            <x-ui.input name="capacity" id="capacity" type="number" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.rooms.floor')" for="floor">
            <x-ui.input name="floor" id="floor" />
        </x-ui.field>
        <x-ui.button type="submit">{{ __('organization::screens.save') }}</x-ui.button>
    </form>
    @forelse ($rooms as $room)
        <p class="text-sm">{{ $room->name }} — {{ $room->type->label() }}</p>
    @empty
        <p class="text-sm text-ink-muted">{{ __('organization::screens.rooms.empty') }}</p>
    @endforelse
@endcomponent
