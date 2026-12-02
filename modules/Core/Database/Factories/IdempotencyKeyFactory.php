<?php

declare(strict_types=1);

namespace Modules\Core\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use Modules\Core\Models\IdempotencyKey;

/**
 * @extends Factory<IdempotencyKey>
 */
final class IdempotencyKeyFactory extends Factory
{
    protected $model = IdempotencyKey::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => static function (): int {
                $userModel = Relation::getMorphedModel('user');
                if ($userModel === null || ! is_subclass_of($userModel, Model::class)) {
                    throw new \RuntimeException('User morph alias is not registered.');
                }

                /** @var Model $user */
                $user = Factory::factoryForModel($userModel)->create();

                return (int) $user->getKey();
            },
            'idempotency_key' => (string) Str::ulid(),
            'route_name' => 'app.fee.payments.store',
            'request_hash' => hash('sha256', (string) Str::ulid()),
            'response_status' => 201,
            'response_ref_type' => null,
            'response_ref_id' => null,
            'expires_at' => now()->addHours(24),
        ];
    }
}
