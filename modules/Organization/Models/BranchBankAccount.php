<?php

declare(strict_types=1);

namespace Modules\Organization\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Concerns\HasPublicUlid;
use Modules\Core\Tenancy\BelongsToBranch;
use Modules\Core\Tenancy\BelongsToOrganization;
use Modules\Organization\Database\Factories\BranchBankAccountFactory;

/**
 * @property int $id
 * @property string $uuid
 * @property int $organization_id
 * @property int $branch_id
 * @property string $bank_name
 * @property string|null $bank_branch
 * @property string $account_title
 * @property string $account_number
 * @property string|null $iban
 * @property bool $is_default_for_vouchers
 * @property int $sort_order
 * @property bool $is_active
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property int|null $deleted_by
 */
final class BranchBankAccount extends Model
{
    use BelongsToBranch;
    use BelongsToOrganization;

    /** @use HasFactory<BranchBankAccountFactory> */
    use HasFactory;

    use HasPublicUlid;
    use SoftDeletes;

    protected $table = 'branch_bank_accounts';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'bank_name',
        'bank_branch',
        'account_title',
        'account_number',
        'iban',
        'is_default_for_vouchers',
        'sort_order',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'branch_id' => 'integer',
            'is_default_for_vouchers' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }
}
