<?php

declare(strict_types=1);

namespace Modules\Organization\Providers;

use Modules\Core\Contracts\Tenancy\ScopeCodeResolver;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\BranchBankAccount;
use Modules\Organization\Models\Department;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Organization;
use Modules\Organization\Models\Room;
use Modules\Organization\Models\Shift;
use Modules\Organization\Services\OrganizationScopeCodeResolver;

final class OrganizationServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'organization';

    public function register(): void
    {
        $this->app->singleton(ScopeCodeResolver::class, OrganizationScopeCodeResolver::class);
    }

    protected function routeFiles(): array
    {
        return [];
    }

    protected function morphMap(): array
    {
        return [
            'organization' => Organization::class,
            'institution' => Institution::class,
            'branch' => Branch::class,
            'branch_bank_account' => BranchBankAccount::class,
            'department' => Department::class,
            'shift' => Shift::class,
            'room' => Room::class,
        ];
    }
}
