@component('layouts.app', ['title' => __('organization::screens.bank_accounts.title')])
    <x-ui.page-header :title="__('organization::screens.bank_accounts.title')" />
    <form method="post" action="{{ route('app.organization.bank_accounts.store') }}" class="mb-8 grid max-w-xl gap-4">
        @csrf
        <x-ui.field :label="__('organization::screens.bank_accounts.branch')" for="branch_uuid" required>
            <select name="branch_uuid" id="branch_uuid" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required>
                @foreach ($branches as $branch)
                    <option value="{{ $branch->uuid }}">{{ $branch->name }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.bank_accounts.bank_name')" for="bank_name" required>
            <x-ui.input name="bank_name" id="bank_name" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.bank_accounts.bank_branch')" for="bank_branch">
            <x-ui.input name="bank_branch" id="bank_branch" />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.bank_accounts.account_title')" for="account_title" required>
            <x-ui.input name="account_title" id="account_title" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.bank_accounts.account_number')" for="account_number" required>
            <x-ui.input name="account_number" id="account_number" required />
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.bank_accounts.iban')" for="iban">
            <x-ui.input name="iban" id="iban" />
        </x-ui.field>
        <label class="flex items-center gap-2 text-sm" for="is_default_for_vouchers">
            <input type="checkbox" name="is_default_for_vouchers" id="is_default_for_vouchers" value="1">
            <span>{{ __('organization::screens.bank_accounts.default') }}</span>
        </label>
        <x-ui.button type="submit">{{ __('organization::screens.save') }}</x-ui.button>
    </form>
    @forelse ($accounts as $account)
        <p class="text-sm">{{ $account->bank_name }} — {{ $masker->display($account->account_number, 'account', false) }}</p>
    @empty
        <p class="text-sm text-ink-muted">{{ __('organization::screens.bank_accounts.empty') }}</p>
    @endforelse
@endcomponent
