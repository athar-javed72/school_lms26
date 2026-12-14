<?php

declare(strict_types=1);

namespace Modules\Approval\Database\Factories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Approval\Models\ApprovalDelegation;
use Modules\Identity\Models\User;

/**
 * @extends Factory<ApprovalDelegation>
 */
final class ApprovalDelegationFactory extends Factory
{
    protected $model = ApprovalDelegation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = CarbonImmutable::now()->startOfDay();

        return [
            'delegator_user_id' => User::factory(),
            'delegate_user_id' => User::factory(),
            'request_types' => null,
            'starts_on' => $start->toDateString(),
            'ends_on' => $start->addDays(7)->toDateString(),
            'reason' => 'On leave',
            'revoked_at' => null,
        ];
    }

    public function revoked(): self
    {
        return $this->state(fn (): array => [
            'revoked_at' => now(),
        ]);
    }

    /**
     * @param  list<string>  $types
     */
    public function forTypes(array $types): self
    {
        return $this->state(fn (): array => [
            'request_types' => $types,
        ]);
    }
}
