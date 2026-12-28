<?php

declare(strict_types=1);

namespace Modules\Settings\Data;

use Modules\Settings\Enums\SettingType;

final readonly class SettingDefinition
{
    /**
     * @param  list<string>  $scopes
     * @param  list<string>  $options
     * @param  list<mixed>  $rules
     */
    public function __construct(
        public string $key,
        public SettingType $type,
        public mixed $default,
        public array $scopes,
        public bool $tightenOnly,
        public string $category,
        public string $labelKey,
        public string $helpKey,
        public array $rules = [],
        public array $options = [],
        public string $tightenDirection = 'max',
        public bool $managed = false,
        public ?string $formView = null,
        public ?string $validator = null,
    ) {}
}
