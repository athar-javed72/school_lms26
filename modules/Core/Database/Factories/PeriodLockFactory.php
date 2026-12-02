<?php

declare(strict_types=1);

namespace Modules\Core\Database\Factories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Core\Enums\PeriodLockModule;
use Modules\Core\Enums\PeriodLockStatus;
use Modules\Core\Models\PeriodLock;

/**
 * @extends Factory<PeriodLock>
 */
final class PeriodLockFactory extends Factory
{
    protected $model = PeriodLock::class;

    private static int $sequence = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $offset = ++self::$sequence;
        $periodStart = CarbonImmutable::create(2020, 1, 1)->addMonths($offset)->startOfMonth();

        return [
            'branch_id' => null,
            'module' => PeriodLockModule::Accounting,
            'period_start' => $periodStart->toDateString(),
            'period_end' => $periodStart->endOfMonth()->toDateString(),
            'status' => PeriodLockStatus::Locked,
            'locked_at' => now(),
            'locked_by' => static function (): int {
                $userModel = Relation::getMorphedModel('user');
                if ($userModel === null || ! is_subclass_of($userModel, Model::class)) {
                    throw new \RuntimeException('User morph alias is not registered.');
                }

                /** @var Model $user */
                $user = Factory::factoryForModel($userModel)->create();

                return (int) $user->getKey();
            },
            'unlocked_at' => null,
            'unlocked_by' => null,
            'unlock_request_id' => null,
            'relock_due_at' => null,
        ];
    }
}
