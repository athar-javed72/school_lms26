<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Audit;

use Modules\Core\Data\LoginEventEntry;

interface LoginEventRecorder
{
    public function record(LoginEventEntry $entry): void;
}
