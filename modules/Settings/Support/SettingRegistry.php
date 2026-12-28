<?php

declare(strict_types=1);

namespace Modules\Settings\Support;

use Modules\Settings\Data\SettingDefinition;
use Modules\Settings\Enums\SettingType;

final class SettingRegistry
{
    /**
     * @var array<string, SettingDefinition>
     */
    private array $definitions = [];

    public function register(SettingDefinition $definition): void
    {
        $this->definitions[$definition->key] = $definition;
    }

    public function has(string $key): bool
    {
        return isset($this->definitions[$key]);
    }

    public function get(string $key): SettingDefinition
    {
        if (! isset($this->definitions[$key])) {
            throw new \InvalidArgumentException("Setting [{$key}] is not registered.");
        }

        return $this->definitions[$key];
    }

    /**
     * @return list<SettingDefinition>
     */
    public function all(): array
    {
        $items = array_values($this->definitions);
        usort($items, static fn (SettingDefinition $a, SettingDefinition $b): int => [$a->category, $a->key] <=> [$b->category, $b->key]);

        return $items;
    }

    /**
     * @return list<string>
     */
    public function categories(): array
    {
        $categories = [];
        foreach ($this->definitions as $definition) {
            if ($definition->managed) {
                continue;
            }
            $categories[$definition->category] = true;
        }

        $keys = array_keys($categories);
        sort($keys);

        return $keys;
    }

    /**
     * @return list<SettingDefinition>
     */
    public function forCategory(string $category): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn (SettingDefinition $definition): bool => $definition->category === $category && ! $definition->managed,
        ));
    }

    /**
     * @param  list<string>  $scopes
     * @param  list<string|int>  $rules
     * @param  list<string>  $options
     */
    public function definition(
        string $key,
        SettingType $type,
        mixed $default,
        array $scopes,
        bool $tightenOnly,
        string $category,
        string $labelKey,
        string $helpKey,
        array $rules = [],
        array $options = [],
        string $tightenDirection = 'max',
        bool $managed = false,
        ?string $formView = null,
        ?string $validator = null,
    ): SettingDefinition {
        $definition = new SettingDefinition(
            key: $key,
            type: $type,
            default: $default,
            scopes: $scopes,
            tightenOnly: $tightenOnly,
            category: $category,
            labelKey: $labelKey,
            helpKey: $helpKey,
            rules: $rules,
            options: $options,
            tightenDirection: $tightenDirection,
            managed: $managed,
            formView: $formView,
            validator: $validator,
        );
        $this->register($definition);

        return $definition;
    }
}
