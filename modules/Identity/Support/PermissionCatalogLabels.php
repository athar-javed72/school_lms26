<?php

declare(strict_types=1);

namespace Modules\Identity\Support;

final class PermissionCatalogLabels
{
    public static function module(string $module): string
    {
        return (string) __("{$module}::permissions.module");
    }

    public static function resource(string $module, string $resource): string
    {
        return (string) __("{$module}::permissions.resources.{$resource}");
    }

    public static function action(string $action): string
    {
        return (string) __("identity::permissions.actions.{$action}");
    }
}
