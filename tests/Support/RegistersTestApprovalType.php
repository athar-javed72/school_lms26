<?php

declare(strict_types=1);

namespace Tests\Support;

use Modules\Approval\Data\ApprovalTypeDefinition;
use Modules\Approval\Services\ApprovalTypeRegistry;
use Modules\Core\Data\NumberingFormat;
use Modules\Core\Support\Registries\NumberingFormatRegistry;

final class RegistersTestApprovalType
{
    public static function register(): void
    {
        TestApprovalHandler::reset();

        /** @var ApprovalTypeRegistry $registry */
        $registry = app(ApprovalTypeRegistry::class);

        if (! $registry->has('test_approval')) {
            $registry->register(new ApprovalTypeDefinition(
                type: 'test_approval',
                handler: TestApprovalHandler::class,
                submitPermission: 'approval.request.view',
                approvePermission: 'approval.request.approve',
                rejectPermission: 'approval.request.approve',
                defaultSteps: [
                    [
                        'name' => 'Principal',
                        'resolver_type' => 'principal_of_branch',
                        'mode' => 'any',
                    ],
                    [
                        'name' => 'Owner above threshold',
                        'resolver_type' => 'owner',
                        'mode' => 'any',
                        'condition' => [
                            'field' => 'amount',
                            'op' => '>',
                            'value' => 1000,
                        ],
                    ],
                ],
                sodRules: [],
            ));
        }

        /** @var NumberingFormatRegistry $numbering */
        $numbering = app(NumberingFormatRegistry::class);
        if (! $numbering->has('approval_request')) {
            $numbering->register('approval_request', new NumberingFormat(
                format: 'APR-{YYYY}-{SEQ:5}',
                padding: 5,
            ));
        }
    }
}
