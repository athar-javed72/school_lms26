<?php

declare(strict_types=1);

namespace Modules\Audit\Http\Controllers\Platform;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Routing\Controller as BaseController;

abstract class Controller extends BaseController
{
    use AuthorizesRequests;
}
