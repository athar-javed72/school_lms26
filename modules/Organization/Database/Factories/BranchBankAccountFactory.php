<?php

declare(strict_types=1);

namespace Modules\Organization\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\BranchBankAccount;

/**
 * @extends Factory<BranchBankAccount>
 */
final class BranchBankAccountFactory extends Factory
{
    protected $model = BranchBankAccount::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bank_name' => 'Meezan Bank',
            'bank_branch' => 'Gulberg Branch',
            'account_title' => 'School Fee Collection',
            'account_number' => fake()->unique()->numerify('0101########'),
            'iban' => 'PK36MEZN'.fake()->numerify('000101##########'),
            'is_default_for_vouchers' => true,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    public function forBranch(Branch $branch): self
    {
        return $this->afterMaking(function (BranchBankAccount $account) use ($branch): void {
            $account->branch_id = $branch->id;
        });
    }
}
