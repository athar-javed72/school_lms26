<?php

declare(strict_types=1);

namespace Modules\Organization\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Organization\Enums\RoomType;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Room;

/**
 * @extends Factory<Room>
 */
final class RoomFactory extends Factory
{
    protected $model = Room::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Room '.fake()->numerify('###'),
            'code' => 'RM-'.Str::upper(Str::random(5)),
            'type' => RoomType::Classroom,
            'capacity' => 35,
            'floor' => 'Ground',
            'is_active' => true,
        ];
    }

    public function forBranch(Branch $branch): self
    {
        return $this->afterMaking(function (Room $room) use ($branch): void {
            $room->branch_id = $branch->id;
        });
    }
}
