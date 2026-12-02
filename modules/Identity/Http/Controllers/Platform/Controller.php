<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\Platform;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    use AuthorizesRequests;
}
