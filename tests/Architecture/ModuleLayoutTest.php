<?php

declare(strict_types=1);

use Illuminate\Support\Str;

it('enforces the D08 8.6 and 8.8 module directory anatomy', function (): void {
    /** @var array<string, array{folder: string}> $manifest */
    $manifest = config('modules');
    $expectedFolders = array_values(array_map(
        static fn (array $meta): string => $meta['folder'],
        $manifest,
    ));

    $modulesRoot = base_path('modules');
    $actualFolders = [];

    foreach (new DirectoryIterator($modulesRoot) as $entry) {
        if ($entry->isDot() || ! $entry->isDir()) {
            continue;
        }
        $actualFolders[] = $entry->getFilename();
    }

    sort($expectedFolders);
    sort($actualFolders);

    expect($actualFolders)->toBe($expectedFolders);

    $allowedTopLevel = [
        'Actions', 'Adapters', 'Approval', 'Casts', 'Concerns', 'Console', 'Contracts',
        'Contributions', 'Data', 'Database', 'Definitions', 'Enums', 'Events', 'Exceptions',
        'Exports', 'Http', 'Imports', 'Jobs', 'Listeners', 'Logging', 'Masking', 'Models', 'Money',
        'Notifications', 'Policies', 'Providers', 'Queries', 'Routing', 'Rules', 'Services',
        'Support', 'Tenancy', 'View', 'config', 'lang', 'resources', 'routes',
    ];

    $allowedControllers = ['App', 'Guardian', 'Student', 'Platform', 'Auth', 'PublicSite', 'Webhooks', 'Adms', 'Api'];
    $allowedViews = ['app', 'guardian', 'student', 'platform', 'public', 'pdf', 'mail', 'components'];
    $allowedRoutes = ['app.php', 'guardian.php', 'student.php', 'platform.php', 'auth.php', 'public.php', 'webhooks.php', 'adms.php', 'api.php', 'home.php'];

    $violations = [];

    foreach ($manifest as $moduleKey => $meta) {
        $modulePath = $modulesRoot.DIRECTORY_SEPARATOR.$meta['folder'];
        $moduleKebab = Str::kebab(Str::camel($moduleKey));

        foreach (new DirectoryIterator($modulePath) as $dir) {
            if ($dir->isDot() || ! $dir->isDir()) {
                continue;
            }
            $name = $dir->getFilename();
            if (! in_array($name, $allowedTopLevel, true)) {
                $violations[] = "modules/{$meta['folder']}/{$name} is not an allowed module directory.";
            }
        }

        $testsLower = $modulePath.DIRECTORY_SEPARATOR.'tests';
        $testsUpper = $modulePath.DIRECTORY_SEPARATOR.'Tests';
        if (is_dir($testsLower) || is_dir($testsUpper)) {
            $violations[] = "modules/{$meta['folder']} must not contain tests.";
        }

        $checkSubdirs = function (string $relative, array $allowed) use ($modulePath, $meta, &$violations): void {
            $full = $modulePath.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (! is_dir($full)) {
                return;
            }
            foreach (new DirectoryIterator($full) as $dir) {
                if ($dir->isDot() || ! $dir->isDir()) {
                    continue;
                }
                if (! in_array($dir->getFilename(), $allowed, true)) {
                    $violations[] = "modules/{$meta['folder']}/{$relative}/{$dir->getFilename()} is not allowed.";
                }
            }
        };

        $checkSubdirs('Console', ['Commands']);
        $checkSubdirs('Database', ['Factories', 'Migrations', 'Seeders', 'Schema']);
        $checkSubdirs('Http', ['Controllers', 'Middleware', 'Requests', 'Resources']);
        $checkSubdirs('Http/Controllers', $allowedControllers);
        $checkSubdirs('Http/Controllers/Api', ['V1']);
        $checkSubdirs('Http/Resources', ['Internal', 'V1']);
        $checkSubdirs('View', ['Components']);
        $checkSubdirs('lang', ['en', 'ur']);
        $checkSubdirs('resources', ['js', 'views']);
        $checkSubdirs('resources/js', ['app', 'portal']);
        $checkSubdirs('resources/views', $allowedViews);
        $checkSubdirs('resources/views/components', [$moduleKebab]);

        $routesDir = $modulePath.DIRECTORY_SEPARATOR.'routes';
        if (is_dir($routesDir)) {
            foreach (new DirectoryIterator($routesDir) as $file) {
                if ($file->isDot() || $file->isDir()) {
                    continue;
                }
                if (! in_array($file->getFilename(), $allowedRoutes, true)) {
                    $violations[] = "modules/{$meta['folder']}/routes/{$file->getFilename()} is not an allowed route file.";
                }
            }
        }
    }

    expect($violations)->toBe([]);
});
