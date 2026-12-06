<?php

declare(strict_types=1);

namespace Modules\Approval\Services\Resolvers;

final class ExamControllerOfBranch extends RoleSlugResolver
{
    public function key(): string
    {
        return 'exam_controller_of_branch';
    }

    protected function roleSlug(): string
    {
        return 'exam_controller';
    }
}
