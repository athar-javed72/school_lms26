<?php

declare(strict_types=1);

namespace Modules\Core\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Core\Models\FileAttachment;
use Modules\Core\Models\StoredFile;

/**
 * @extends Factory<FileAttachment>
 */
final class FileAttachmentFactory extends Factory
{
    protected $model = FileAttachment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'stored_file_id' => StoredFile::factory(),
            'attachable_type' => 'branch',
            'attachable_id' => static function (): int {
                $branchModel = Relation::getMorphedModel('branch');
                if ($branchModel === null || ! is_subclass_of($branchModel, Model::class)) {
                    throw new \RuntimeException('Branch morph alias is not registered.');
                }

                $existing = $branchModel::query()->value('id');
                if ($existing !== null) {
                    return (int) $existing;
                }

                /** @var Model $created */
                $created = Factory::factoryForModel($branchModel)->create();

                return (int) $created->getKey();
            },
            'collection' => 'documents',
            'sort_order' => 0,
            'caption' => null,
        ];
    }
}
