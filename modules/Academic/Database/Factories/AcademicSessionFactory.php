<?php

declare(strict_types=1);

namespace Modules\Academic\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Models\AcademicSession;
use Modules\Organization\Models\Institution;

/**
 * @extends Factory<AcademicSession>
 */
final class AcademicSessionFactory extends Factory
{
    protected $model = AcademicSession::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $year = fake()->unique()->numberBetween(2000, 2999);

        return [
            'institution_id' => Institution::factory(),
            'track' => AcademicTrack::National,
            'name' => sprintf('%d-%d', $year, $year + 1),
            'starts_on' => sprintf('%d-04-01', $year),
            'ends_on' => sprintf('%d-03-31', $year + 1),
            'admission_opens_on' => sprintf('%d-02-01', $year),
            'admission_closes_on' => sprintf('%d-04-30', $year),
            'promotion_date' => sprintf('%d-03-31', $year + 1),
            'status' => SessionStatus::Planning,
            'uuid' => (string) Str::ulid(),
        ];
    }

    public function active(): self
    {
        return $this->state(static fn (): array => [
            'status' => SessionStatus::Active,
            'activated_at' => now('UTC'),
        ]);
    }

    public function closing(): self
    {
        return $this->state(static fn (): array => [
            'status' => SessionStatus::Closing,
            'activated_at' => now('UTC')->subMonths(11),
            'closing_started_at' => now('UTC'),
        ]);
    }

    public function closed(): self
    {
        return $this->state(static fn (): array => [
            'status' => SessionStatus::Closed,
            'activated_at' => now('UTC')->subMonths(12),
            'closing_started_at' => now('UTC')->subDays(7),
            'closed_at' => now('UTC'),
        ]);
    }
}
