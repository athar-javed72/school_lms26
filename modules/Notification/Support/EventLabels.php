<?php

declare(strict_types=1);

namespace Modules\Notification\Support;

use Illuminate\Support\Str;

/**
 * Human labels for registry keys on the notification screens. Events from modules that ship
 * later fall back to a readable form of their key until they add a translation.
 */
final class EventLabels
{
    public static function event(string $eventKey): string
    {
        return self::translated("notification::screens.events.{$eventKey}", (string) Str::of($eventKey)->after('.')->replace('_', ' ')->ucfirst());
    }

    public static function group(string $module): string
    {
        return self::translated("notification::screens.groups.{$module}", (string) Str::of($module)->replace('_', ' ')->ucfirst());
    }

    public static function resolver(string $resolverKey): string
    {
        return self::translated("notification::screens.resolvers.{$resolverKey}", (string) Str::of($resolverKey)->replace('_', ' ')->ucfirst());
    }

    private static function translated(string $key, string $fallback): string
    {
        $value = __($key);

        return is_string($value) && $value !== $key ? $value : $fallback;
    }
}
