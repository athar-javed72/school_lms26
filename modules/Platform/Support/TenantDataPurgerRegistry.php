<?php

declare(strict_types=1);

namespace Modules\Platform\Support;

/**
 * DEC-51 preparation. Module purgers register here later. This step does not delete tenant data.
 */
final class TenantDataPurgerRegistry
{
    /**
     * @var list<class-string>
     */
    private array $purgers = [];

    /**
     * @param  class-string  $purger
     */
    public function register(string $purger): void
    {
        $this->purgers[] = $purger;
    }

    /**
     * @return list<class-string>
     */
    public function purgers(): array
    {
        return $this->purgers;
    }
}
