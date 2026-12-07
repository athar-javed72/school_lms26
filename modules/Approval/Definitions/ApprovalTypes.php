<?php

declare(strict_types=1);

namespace Modules\Approval\Definitions;

use Modules\Approval\Approval\PeriodUnlockHandler;
use Modules\Approval\Data\ApprovalTypeDefinition;

final class ApprovalTypes
{
    /**
     * @return list<ApprovalTypeDefinition>
     */
    public static function definitions(): array
    {
        return [
            new ApprovalTypeDefinition(
                type: 'period_unlock',
                handler: PeriodUnlockHandler::class,
                submitPermission: 'core.period_lock.lock',
                approvePermission: 'core.period_lock.unlock',
                rejectPermission: 'core.period_lock.unlock',
                defaultSteps: [
                    [
                        'name' => 'Principal',
                        'resolver_type' => 'principal_of_branch',
                        'resolver_config' => [],
                        'mode' => 'any',
                        'condition' => [
                            'field' => 'module',
                            'op' => 'in',
                            'value' => ['attendance', 'examination', 'staff_attendance'],
                        ],
                    ],
                    [
                        'name' => 'Owner',
                        'resolver_type' => 'owner',
                        'resolver_config' => [],
                        'mode' => 'any',
                        'condition' => [
                            'field' => 'module',
                            'op' => 'in',
                            'value' => ['fee', 'accounting', 'payroll', 'session'],
                        ],
                    ],
                ],
                notifyOnlyRoles: [],
                sodRules: ['SOD-10'],
                release: 'R1',
            ),
        ];
    }
}
