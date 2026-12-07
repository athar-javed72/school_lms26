<?php

declare(strict_types=1);

namespace Modules\Approval\Http\Controllers\App;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    use AuthorizesRequests;
}
