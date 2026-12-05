<?php

declare(strict_types=1);

namespace Modules\Organization\Http\Controllers\App;

use Modules\Core\Tenancy\TenantContext;
use Modules\Organization\Models\Organization;

abstract class Controller
{
    protected function actorId(): int
    {
        $id = auth()->id();
        abort_unless(is_numeric($id), 403);

        return (int) $id;
    }

    protected function organization(): Organization
    {
        $id = app(TenantContext::class)->requireOrganization();

        return Organization::query()->findOrFail($id);
    }
}
