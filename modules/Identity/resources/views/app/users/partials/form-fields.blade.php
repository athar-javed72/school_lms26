@php
    $user = $user ?? null;
@endphp
<x-ui.field :label="__('identity::screens.users.fields.name')" for="name" required>
    <x-ui.input name="name" id="name" :value="old('name', $user?->name)" required />
</x-ui.field>
<x-ui.field :label="__('identity::screens.users.fields.name_ur')" for="name_ur">
    <x-ui.input name="name_ur" id="name_ur" :value="old('name_ur', $user?->name_ur)" dir="rtl" />
</x-ui.field>
<x-ui.field :label="__('identity::screens.users.fields.email')" for="email">
    <x-ui.input name="email" id="email" type="email" :value="old('email', $user?->email)" />
</x-ui.field>
<x-ui.field :label="__('identity::screens.users.fields.mobile')" for="mobile">
    <x-ui.input name="mobile" id="mobile" :value="old('mobile', $user?->mobile_e164)" />
</x-ui.field>
<x-ui.field :label="__('identity::screens.users.fields.username')" for="username">
    <x-ui.input name="username" id="username" :value="old('username', $user?->username)" />
</x-ui.field>
<x-ui.field :label="__('identity::screens.users.fields.locale')" for="locale">
    <select name="locale" id="locale" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required>
        <option value="en" @selected(old('locale', $user?->locale ?? 'en') === 'en')>English</option>
        <option value="ur" @selected(old('locale', $user?->locale ?? 'en') === 'ur')>اردو</option>
    </select>
</x-ui.field>
<x-ui.field :label="__('identity::screens.users.fields.preferred_branch')" for="preferred_branch_uuid">
    <select name="preferred_branch_uuid" id="preferred_branch_uuid" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
        <option value="">{{ __('ui.not_set') }}</option>
        @foreach ($branches as $branch)
            <option value="{{ $branch->uuid }}" @selected(old('preferred_branch_uuid', $user?->preferredBranch?->uuid) === $branch->uuid)>
                {{ $branch->name }}
            </option>
        @endforeach
    </select>
</x-ui.field>
@if ($user === null)
    <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" name="send_invite" id="send_invite" value="1" checked class="rounded border-border" />
        {{ __('identity::screens.users.fields.send_invite') }}
    </label>
@endif
