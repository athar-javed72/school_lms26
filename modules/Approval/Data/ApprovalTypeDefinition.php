<?php

declare(strict_types=1);

namespace Modules\Approval\Data;

use Modules\Approval\Contracts\ApprovalHandler;

/**
 * @phpstan-type StepDefinition array{
 *     name: string,
 *     resolver_type: string,
 *     resolver_config?: array<string, mixed>,
 *     mode?: string,
 *     condition?: array<string, mixed>|null,
 *     skip_rule?: array<string, mixed>|null,
 *     sla_hours?: int|null
 * }
 */
final readonly class ApprovalTypeDefinition
{
    /**
     * @param  class-string<ApprovalHandler>  $handler
     * @param  list<StepDefinition>  $defaultSteps
     * @param  list<string>  $notifyOnlyRoles
     * @param  list<string>  $sodRules
     */
    public function __construct(
        public string $type,
        public string $handler,
        public string $submitPermission,
        public string $approvePermission,
        public string $rejectPermission,
        public array $defaultSteps,
        public array $notifyOnlyRoles = [],
        public array $sodRules = [],
        public string $release = 'R1',
    ) {}
}
