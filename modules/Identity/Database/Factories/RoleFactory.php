<?php

declare(strict_types=1);

namespace Modules\Identity\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Core\Enums\Portal;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Identity\Models\Role;

/**
 * @extends Factory<Role>
 */
final class RoleFactory extends Factory
{
    protected $model = Role::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $suffix = Str::lower(Str::random(8));

        return [
            'slug' => "custom_{$suffix}",
            'name' => 'Custom Role '.Str::upper($suffix),
            'name_ur' => null,
            'portal' => Portal::App,
            'template_slug' => null,
            'template_version' => null,
            'is_customized' => true,
            'is_locked' => false,
            'default_visibility' => VisibilityLevel::Branch,
            'requires_two_factor' => false,
            'description' => null,
        ];
    }

    public function platform(): self
    {
        return $this->state(fn (): array => [
            'organization_id' => null,
            'portal' => Portal::Platform,
            'default_visibility' => VisibilityLevel::Organization,
            'requires_two_factor' => true,
        ]);
    }
}
