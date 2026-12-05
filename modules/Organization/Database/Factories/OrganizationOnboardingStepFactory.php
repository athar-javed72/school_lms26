<?php

declare(strict_types=1);

namespace Modules\Organization\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use Modules\Organization\Models\OrganizationOnboardingStep;

/**
 * @extends Factory<OrganizationOnboardingStep>
 */
final class OrganizationOnboardingStepFactory extends Factory
{
    protected $model = OrganizationOnboardingStep::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'step_key' => 'step-'.Str::lower(Str::random(8)),
            'completed_at' => now(),
            'completed_by' => static function (): int {
                $userModel = Relation::getMorphedModel('user');
                if ($userModel === null || ! is_subclass_of($userModel, Model::class)) {
                    throw new \RuntimeException('User morph alias is not registered.');
                }

                /** @var Model $user */
                $user = Factory::factoryForModel($userModel)->create();

                return (int) $user->getKey();
            },
        ];
    }
}
