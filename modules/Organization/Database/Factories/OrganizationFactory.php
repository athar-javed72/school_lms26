<?php

declare(strict_types=1);

namespace Modules\Organization\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Enums\OrganizationStatus;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Organization;

/**
 * @extends Factory<Organization>
 */
final class OrganizationFactory extends Factory
{
    protected $model = Organization::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $slug = 'school-'.Str::lower(Str::random(8));
        $name = fake()->company().' School';

        return [
            'slug' => $slug,
            'legal_name' => $name.' (Pvt) Ltd',
            'display_name' => $name,
            'display_name_ur' => null,
            'status' => OrganizationStatus::Active,
            'timezone' => 'Asia/Karachi',
            'currency' => 'PKR',
            'default_locale' => 'en',
            'fiscal_year_start_month' => 7,
            'ntn' => null,
            'address' => fake()->streetAddress(),
            'city' => 'Lahore',
            'phone' => '+92300'.fake()->numerify('#######'),
            'email' => fake()->unique()->safeEmail(),
            'logo_file_id' => null,
            'trial_ends_at' => null,
            'suspended_at' => null,
            'archived_at' => null,
        ];
    }

    public function trial(): self
    {
        return $this->state(fn (): array => [
            'status' => OrganizationStatus::Trial,
            'trial_ends_at' => now()->addDays(14),
        ]);
    }

    public function suspended(): self
    {
        return $this->state(fn (): array => [
            'status' => OrganizationStatus::Suspended,
            'suspended_at' => now(),
        ]);
    }

    public function archived(): self
    {
        return $this->state(fn (): array => [
            'status' => OrganizationStatus::Archived,
            'archived_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function withInstitution(array $attributes = []): self
    {
        return $this->afterCreating(function (Organization $organization) use ($attributes): void {
            $context = Tenancy::current();
            $previous = $context->snapshot();

            try {
                Tenancy::actAs($organization);
                Institution::factory()->create($attributes);
            } finally {
                $context->restore($previous);
                Tenancy::syncLaravelContext($context);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function withBranch(array $attributes = []): self
    {
        return $this->afterCreating(function (Organization $organization) use ($attributes): void {
            $context = Tenancy::current();
            $previous = $context->snapshot();

            try {
                Tenancy::actAs($organization);
                $institution = $organization->institutions()->first() ?? Institution::factory()->create();

                Branch::factory()->create(array_merge([
                    'institution_id' => $institution->id,
                ], $attributes));
            } finally {
                $context->restore($previous);
                Tenancy::syncLaravelContext($context);
            }
        });
    }
}
