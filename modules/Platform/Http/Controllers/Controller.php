<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers;

abstract class Controller
{
    protected function actorId(): int
    {
        $id = auth()->id();
        abort_unless(is_numeric($id), 403);

        return (int) $id;
    }
}
