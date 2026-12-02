<?php

declare(strict_types=1);

namespace Tests\Support;

use Modules\Organization\Models\Branch;
use Modules\Organization\Models\BranchBankAccount;
use Modules\Organization\Models\Department;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Organization;
use Modules\Organization\Models\Room;
use Modules\Organization\Models\Shift;
use Modules\Platform\Models\OrganizationDomain;

final readonly class TwoTenantFixture
{
    /**
     * @param  array{
     *     organization: Organization,
     *     domain: OrganizationDomain,
     *     institution: Institution,
     *     branch1: Branch,
     *     branch2: Branch,
     *     bankAccount1: BranchBankAccount,
     *     bankAccount2: BranchBankAccount,
     *     departmentOrg: Department,
     *     departmentBranch1: Department,
     *     shift1: Shift,
     *     shift2: Shift,
     *     room1: Room,
     *     room2: Room
     * }  $tenantA
     * @param  array{
     *     organization: Organization,
     *     domain: OrganizationDomain,
     *     institution: Institution,
     *     branch1: Branch,
     *     branch2: Branch,
     *     bankAccount1: BranchBankAccount,
     *     bankAccount2: BranchBankAccount,
     *     departmentOrg: Department,
     *     departmentBranch1: Department,
     *     shift1: Shift,
     *     shift2: Shift,
     *     room1: Room,
     *     room2: Room
     * }  $tenantB
     */
    public function __construct(
        public Organization $orgA,
        public Organization $orgB,
        public array $tenantA,
        public array $tenantB,
    ) {}

    public static function create(): self
    {
        $tenantA = self::seedTenant('alpha');
        $tenantB = self::seedTenant('beta');

        return new self(
            orgA: $tenantA['organization'],
            orgB: $tenantB['organization'],
            tenantA: $tenantA,
            tenantB: $tenantB,
        );
    }

    /**
     * @return array{
     *     organization: Organization,
     *     domain: OrganizationDomain,
     *     institution: Institution,
     *     branch1: Branch,
     *     branch2: Branch,
     *     bankAccount1: BranchBankAccount,
     *     bankAccount2: BranchBankAccount,
     *     departmentOrg: Department,
     *     departmentBranch1: Department,
     *     shift1: Shift,
     *     shift2: Shift,
     *     room1: Room,
     *     room2: Room
     * }
     */
    private static function seedTenant(string $label): array
    {
        $rootDomain = (string) config('darsora.root_domain', 'darsora.test');
        $organization = Organization::factory()->create([
            'display_name' => ucfirst($label).' School System',
        ]);

        $domain = OrganizationDomain::factory()->create([
            'organization_id' => $organization->id,
            'domain' => "{$organization->slug}.{$rootDomain}",
        ]);

        return InTenant::run($organization, static function () use ($organization, $domain, $label): array {
            $institution = Institution::factory()->create([
                'name' => ucfirst($label).' Institution',
            ]);

            $branch1 = Branch::factory()->forInstitution($institution)->create([
                'code' => strtoupper($label).'-B1',
                'name' => ucfirst($label).' Branch 1',
            ]);

            $branch2 = Branch::factory()->forInstitution($institution)->create([
                'code' => strtoupper($label).'-B2',
                'name' => ucfirst($label).' Branch 2',
            ]);

            $departmentOrg = Department::factory()->create([
                'name' => ucfirst($label).' Academics',
            ]);

            $departmentBranch1 = Department::factory()->forBranch($branch1)->create([
                'name' => ucfirst($label).' Science',
            ]);

            [$bankAccount1, $shift1, $room1] = InTenant::branch($organization, $branch1, static fn (): array => [
                BranchBankAccount::factory()->create(),
                Shift::factory()->default()->create(['name' => 'Morning']),
                Room::factory()->create(['code' => 'R101', 'name' => 'Room 101']),
            ]);

            [$bankAccount2, $shift2, $room2] = InTenant::branch($organization, $branch2, static fn (): array => [
                BranchBankAccount::factory()->create(),
                Shift::factory()->create(['name' => 'Evening']),
                Room::factory()->create(['code' => 'R201', 'name' => 'Room 201']),
            ]);

            return [
                'organization' => $organization,
                'domain' => $domain,
                'institution' => $institution,
                'branch1' => $branch1,
                'branch2' => $branch2,
                'bankAccount1' => $bankAccount1,
                'bankAccount2' => $bankAccount2,
                'departmentOrg' => $departmentOrg,
                'departmentBranch1' => $departmentBranch1,
                'shift1' => $shift1,
                'shift2' => $shift2,
                'room1' => $room1,
                'room2' => $room2,
            ];
        });
    }
}
