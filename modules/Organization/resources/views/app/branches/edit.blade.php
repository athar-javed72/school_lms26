@component('layouts.app', ['title' => __('organization::screens.branches.edit')])
    <x-ui.page-header :title="__('organization::screens.branches.edit')" />
    <form method="post" action="{{ route('app.organization.branches.update', $branch) }}" class="grid max-w-xl gap-4">
        @csrf
        @method('PUT')
        <x-ui.field :label="__('organization::screens.branches.code')" for="code" required>
            <x-ui.input name="code" id="code" :value="$branch->code" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.branches.name')" for="name" required>
            <x-ui.input name="name" id="name" :value="$branch->name" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.branches.name_ur')" for="name_ur">
            <x-ui.input name="name_ur" id="name_ur" dir="rtl" :value="$branch->name_ur" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.branches.address')" for="address">
            <x-ui.input name="address" id="address" :value="$branch->address" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.branches.city')" for="city">
            <x-ui.input name="city" id="city" :value="$branch->city" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.branches.phone')" for="phone">
            <x-ui.input name="phone" id="phone" type="tel" :value="$branch->phone" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.branches.latitude')" for="latitude">
            <x-ui.input name="latitude" id="latitude" :value="$branch->latitude" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.branches.longitude')" for="longitude">
            <x-ui.input name="longitude" id="longitude" :value="$branch->longitude" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.branches.radius')" for="geofence_radius_m">
            <x-ui.input name="geofence_radius_m" id="geofence_radius_m" type="number" :value="$branch->geofence_radius_m" />
        </x-ui.field>
        <x-ui.button type="submit">{{ __('organization::screens.save') }}</x-ui.button>
    </form>
@endcomponent
