<?php

declare(strict_types=1);

namespace Modules\Organization\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Core\Services\PiiMasker;
use Modules\Organization\Actions\SaveBranchBankAccount;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\BranchBankAccount;

final class BankAccountController extends Controller
{
    public function index(PiiMasker $masker): View
    {
        Gate::authorize('organization.bank_account.view');

        $accounts = BranchBankAccount::query()->with('branch')->orderByDesc('id')->get();

        return view('organization::app.bank-accounts.index', [
            'accounts' => $accounts,
            'branches' => Branch::query()->orderBy('name')->get(),
            'masker' => $masker,
        ]);
    }

    public function store(Request $request, SaveBranchBankAccount $action): RedirectResponse
    {
        Gate::authorize('organization.bank_account.create');

        $data = $this->validated($request);
        $branch = Branch::query()->where('uuid', $data['branch_uuid'])->firstOrFail();

        $action->execute(
            account: null,
            branch: $branch,
            bankName: $data['bank_name'],
            bankBranch: $data['bank_branch'] ?? null,
            accountTitle: $data['account_title'],
            accountNumber: $data['account_number'],
            iban: $data['iban'] ?? null,
            isDefault: (bool) ($data['is_default_for_vouchers'] ?? false),
        );

        return back()->with('toast', __('organization::screens.bank_accounts.saved'));
    }

    public function update(Request $request, BranchBankAccount $bankAccount, SaveBranchBankAccount $action): RedirectResponse
    {
        Gate::authorize('organization.bank_account.update');

        $data = $this->validated($request);
        $branch = Branch::query()->where('uuid', $data['branch_uuid'])->firstOrFail();

        $action->execute(
            account: $bankAccount,
            branch: $branch,
            bankName: $data['bank_name'],
            bankBranch: $data['bank_branch'] ?? null,
            accountTitle: $data['account_title'],
            accountNumber: $data['account_number'],
            iban: $data['iban'] ?? null,
            isDefault: (bool) ($data['is_default_for_vouchers'] ?? false),
        );

        return back()->with('toast', __('organization::screens.bank_accounts.saved'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'branch_uuid' => ['required', 'string'],
            'bank_name' => ['required', 'string', 'max:120'],
            'bank_branch' => ['nullable', 'string', 'max:120'],
            'account_title' => ['required', 'string', 'max:200'],
            'account_number' => ['required', 'string', 'max:40'],
            'iban' => ['nullable', 'string', 'max:34'],
            'is_default_for_vouchers' => ['nullable', 'boolean'],
        ]);
    }
}
