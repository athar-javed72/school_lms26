<?php

declare(strict_types=1);

namespace Modules\Core\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Core\Enums\BulkOperationStatus;
use Modules\Core\Models\BulkOperation;

/**
 * @extends Factory<BulkOperation>
 */
final class BulkOperationFactory extends Factory
{
    protected $model = BulkOperation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'operation_type' => 'voucher_generation',
            'user_id' => static function (): int {
                $userModel = Relation::getMorphedModel('user');
                if ($userModel === null || ! is_subclass_of($userModel, Model::class)) {
                    throw new \RuntimeException('User morph alias is not registered.');
                }

                /** @var class-string<Model> $userModel */
                $user = Factory::factoryForModel($userModel)->create();

                return (int) $user->getKey();
            },
            'branch_id' => null,
            'parameters' => ['month' => '2026-12'],
            'job_batch_id' => null,
            'status' => BulkOperationStatus::Pending,
            'total_items' => 10,
            'processed_items' => 0,
            'failed_items' => 0,
            'result_file_id' => null,
            'summary' => null,
            'started_at' => null,
            'finished_at' => null,
        ];
    }
}
