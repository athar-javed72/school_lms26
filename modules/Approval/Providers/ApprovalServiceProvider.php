<?php

declare(strict_types=1);

namespace Modules\Approval\Providers;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Approval\Console\Commands\DailyDigestCommand;
use Modules\Approval\Contracts\ApproverResolver;
use Modules\Approval\Contributions\PendingApprovalsAttentionProvider;
use Modules\Approval\Definitions\ApprovalTypes;
use Modules\Approval\Definitions\Navigation;
use Modules\Approval\Models\ApprovalAction;
use Modules\Approval\Models\ApprovalDelegation;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Models\ApprovalRequestStep;
use Modules\Approval\Models\ApprovalStepAssignee;
use Modules\Approval\Models\ApprovalWorkflow;
use Modules\Approval\Models\ApprovalWorkflowStep;
use Modules\Approval\Services\ApprovalTypeRegistry;
use Modules\Approval\Services\ApproverResolverRegistry;
use Modules\Approval\Services\AssigneeResolver;
use Modules\Approval\Services\ConditionEvaluator;
use Modules\Approval\Services\DelegationLookup;
use Modules\Approval\Services\Resolvers\AccountantOfBranch;
use Modules\Approval\Services\Resolvers\ExamControllerOfBranch;
use Modules\Approval\Services\Resolvers\HrManagerOfBranch;
use Modules\Approval\Services\Resolvers\NamedRole;
use Modules\Approval\Services\Resolvers\OrgAdmin;
use Modules\Approval\Services\Resolvers\Owner;
use Modules\Approval\Services\Resolvers\PrincipalOfBranch;
use Modules\Approval\Services\Resolvers\UserResolver;
use Modules\Approval\Services\Resolvers\VicePrincipalOfBranch;
use Modules\Approval\Services\WorkflowResolver;
use Modules\Core\Contracts\Attention\AttentionItemRegistry;
use Modules\Core\Contracts\Navigation\NavigationRegistry;
use Modules\Core\Data\NumberingFormat;
use Modules\Core\Support\Authorization\SeparationOfDuties;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Core\Support\Registries\NumberingFormatRegistry;

final class ApprovalServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'approval';

    public function register(): void
    {
        $this->app->singleton(ApprovalTypeRegistry::class);
        $this->app->singleton(ApproverResolverRegistry::class);
        $this->app->singleton(WorkflowResolver::class);
        $this->app->singleton(ConditionEvaluator::class);
        $this->app->singleton(DelegationLookup::class);
        $this->app->singleton(AssigneeResolver::class);
    }

    protected function routeFiles(): array
    {
        return ['app'];
    }

    protected function morphMap(): array
    {
        return [
            'approval_workflow' => ApprovalWorkflow::class,
            'approval_workflow_step' => ApprovalWorkflowStep::class,
            'approval_request' => ApprovalRequest::class,
            'approval_request_step' => ApprovalRequestStep::class,
            'approval_step_assignee' => ApprovalStepAssignee::class,
            'approval_action' => ApprovalAction::class,
            'approval_delegation' => ApprovalDelegation::class,
        ];
    }

    protected function consoleCommands(): array
    {
        return [
            DailyDigestCommand::class,
        ];
    }

    protected function contributions(): void
    {
        /** @var ApprovalTypeRegistry $types */
        $types = $this->app->make(ApprovalTypeRegistry::class);
        foreach (ApprovalTypes::definitions() as $definition) {
            $types->register($definition);
        }

        /** @var ApproverResolverRegistry $resolvers */
        $resolvers = $this->app->make(ApproverResolverRegistry::class);
        foreach ($this->defaultResolvers() as $resolver) {
            $resolvers->register($resolver);
        }

        /** @var NavigationRegistry $navigation */
        $navigation = $this->app->make(NavigationRegistry::class);
        $navigation->addMany(Navigation::items());

        /** @var NumberingFormatRegistry $numbering */
        $numbering = $this->app->make(NumberingFormatRegistry::class);
        $numbering->register('approval_request', new NumberingFormat(
            format: 'APR-{YYYY}-{SEQ:5}',
            padding: 5,
        ));

        /** @var SeparationOfDuties $sod */
        $sod = $this->app->make(SeparationOfDuties::class);
        $sod->register('SOD-10', static function (Authenticatable $actor, array $context): bool {
            $requesterId = $context['requester_user_id'] ?? null;
            if (! is_numeric($requesterId)) {
                return true;
            }

            $actorId = $actor->getAuthIdentifier();

            return ! is_numeric($actorId) || (int) $actorId !== (int) $requesterId;
        });

        if ($this->app->bound(AttentionItemRegistry::class)) {
            $this->app->make(AttentionItemRegistry::class)
                ->register($this->app->make(PendingApprovalsAttentionProvider::class));
        }
    }

    /**
     * @return list<ApproverResolver>
     */
    private function defaultResolvers(): array
    {
        return [
            new PrincipalOfBranch,
            new VicePrincipalOfBranch,
            new HrManagerOfBranch,
            new AccountantOfBranch,
            new ExamControllerOfBranch,
            new Owner,
            new OrgAdmin,
            new NamedRole,
            new UserResolver,
        ];
    }
}
