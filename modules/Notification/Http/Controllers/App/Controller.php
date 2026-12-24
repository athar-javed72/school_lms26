<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Controllers\App;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    use AuthorizesRequests;
}
