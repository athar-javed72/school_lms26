<?php

declare(strict_types=1);

it('returns ok from the liveness endpoint', function (): void {
    $this->get('/up')->assertOk();
});
