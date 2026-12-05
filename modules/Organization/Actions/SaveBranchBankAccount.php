<?php

declare(strict_types=1);

namespace Modules\Organization\Actions;

use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\BranchBankAccount;

final class SaveBranchBankAccount
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(
        ?BranchBankAccount $account,
        Branch $branch,
        string $bankName,
        ?string $bankBranch,
        string $accountTitle,
        string $accountNumber,
        ?string $iban,
        bool $isDefault,
    ): BranchBankAccount {
        $creating = $account === null;
        $account ??= new BranchBankAccount;
        $account->branch_id = $branch->id;
        $before = $creating ? null : ['bank_name' => $account->getOriginal('bank_name')];

        $account->fill([
            'bank_name' => $bankName,
            'bank_branch' => $bankBranch,
            'account_title' => $accountTitle,
            'account_number' => $accountNumber,
            'iban' => $iban,
            'is_default_for_vouchers' => $isDefault,
            'is_active' => true,
        ])->save();

        if ($isDefault) {
            BranchBankAccount::query()
                ->where('branch_id', $branch->id)
                ->where('id', '!=', $account->id)
                ->update(['is_default_for_vouchers' => false]);
        }

        $this->audit->record(new AuditEntry(
            action: $creating ? 'organization.bank_account.created' : 'organization.bank_account.updated',
            module: 'organization',
            auditableType: 'branch_bank_account',
            auditableId: (int) $account->id,
            auditableUuid: $account->uuid,
            oldValues: $before,
            newValues: [
                'bank_name' => $bankName,
                'account_number' => $accountNumber,
                'is_default_for_vouchers' => $isDefault,
            ],
        ));

        return $account;
    }
}
