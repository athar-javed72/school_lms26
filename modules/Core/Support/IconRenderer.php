<?php

declare(strict_types=1);

namespace Modules\Core\Support;

use Illuminate\Support\HtmlString;
use InvalidArgumentException;

final class IconRenderer
{
    /**
     * Per-request cache of raw SVG contents keyed by icon name.
     *
     * @var array<string, string>
     */
    private static array $cache = [];

    public static function render(
        string $name,
        string $classes = 'size-5',
        ?string $ariaLabel = null,
    ): HtmlString {
        $sanitizedName = strtolower(trim($name));

        if (preg_match('/^[a-z0-9-]+$/', $sanitizedName) !== 1) {
            throw new InvalidArgumentException("Invalid icon name [{$name}].");
        }

        $rawSvg = self::loadSvg($sanitizedName);

        /** @var list<string> $mirrorIcons */
        $mirrorIcons = config('ui.rtl_mirror_icons', []);
        $rtlClass = in_array($sanitizedName, $mirrorIcons, true) ? ' rtl:-scale-x-100' : '';

        $combinedClasses = trim('shrink-0 '.$classes.$rtlClass);
        $accessibilityAttr = $ariaLabel !== null && $ariaLabel !== ''
            ? 'role="img" aria-label="'.e($ariaLabel).'"'
            : 'aria-hidden="true"';

        $updated = preg_replace(
            '/<svg\b([^>]*)>/',
            '<svg$1 class="'.e($combinedClasses).'" '.$accessibilityAttr.'>',
            $rawSvg,
            1,
        );

        return new HtmlString($updated ?? $rawSvg);
    }

    public static function clearCache(): void
    {
        self::$cache = [];
    }

    private static function loadSvg(string $name): string
    {
        if (isset(self::$cache[$name])) {
            return self::$cache[$name];
        }

        $path = resource_path("svg/icons/{$name}.svg");

        if (! is_file($path)) {
            throw new InvalidArgumentException("Icon [{$name}] does not exist in resources/svg/icons/.");
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new InvalidArgumentException("Unable to read icon [{$name}].");
        }

        // Strip sizing and class attributes from the root <svg> only. Child shapes may
        // legitimately use width/height (for example lock and calendar-check).
        $normalized = preg_replace_callback(
            '/<svg\b([^>]*)>/i',
            static function (array $matches): string {
                $attributes = preg_replace('/\s+(?:class|width|height|aria-hidden)="[^"]*"/i', '', $matches[1]);

                return '<svg'.($attributes ?? $matches[1]).'>';
            },
            trim($contents),
            1,
        );
        $normalized = str_replace(['stroke="#000"', 'stroke="#000000"'], 'stroke="currentColor"', $normalized ?? $contents);

        return self::$cache[$name] = $normalized;
    }
}
