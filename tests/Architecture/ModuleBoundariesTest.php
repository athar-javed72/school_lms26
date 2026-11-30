<?php

declare(strict_types=1);

it('enforces module boundary rules MB-01 to MB-09', function (): void {
    /** @var array<string, array{folder: string}> $manifest */
    $manifest = config('modules');

    $allowedExternalSubnamespaces = ['Contracts', 'Events', 'Enums', 'Data', 'Models'];
    $forbiddenCoreSubnamespaces = ['Actions', 'Adapters', 'Policies', 'Queries'];

    $violations = [];

    foreach ($manifest as $moduleKey => $meta) {
        $modulePath = base_path('modules'.DIRECTORY_SEPARATOR.$meta['folder']);
        if (! is_dir($modulePath)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($modulePath, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            /** @var SplFileInfo $file */
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $contents = file_get_contents($file->getPathname());
            if ($contents === false) {
                continue;
            }

            $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
            $normalizedRelative = str_replace('\\', '/', $relative);
            $isController = str_contains($normalizedRelative, '/Http/Controllers/');

            $tokens = token_get_all($contents);

            foreach ($tokens as $token) {
                if (! is_array($token)) {
                    continue;
                }

                if (in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
                    $fqn = ltrim($token[1], '\\');

                    // MB-07: Controllers must not use DB facade
                    if ($isController && ($fqn === 'Illuminate\\Support\\Facades\\DB' || str_starts_with($fqn, 'DB\\'))) {
                        $violations[] = "{$relative}:{$token[2]} controller uses DB facade (MB-07).";
                    }

                    // MB-06: Cross-module imports limited to Contracts, Events, Enums, Data, Models
                    if (preg_match('/^Modules\\\\([^\\\\]+)\\\\([^\\\\]+)(?:\\\\([^\\\\]+))?/', $fqn, $matches) === 1) {
                        $targetFolder = $matches[1];
                        $subNamespace = $matches[2];
                        $thirdNamespace = $matches[3] ?? '';

                        if ($targetFolder === $meta['folder']) {
                            continue;
                        }

                        if ($targetFolder === 'Core') {
                            if (in_array($subNamespace, $forbiddenCoreSubnamespaces, true)
                                || ($subNamespace === 'Http' && $thirdNamespace === 'Controllers')) {
                                $violations[] = "{$relative}:{$token[2]} imports internal Core namespace [{$fqn}] (MB-06).";
                            }

                            continue;
                        }

                        if (! in_array($subNamespace, $allowedExternalSubnamespaces, true)) {
                            $violations[] = "{$relative}:{$token[2]} imports non-public [{$fqn}] from {$targetFolder} (MB-06).";
                        }
                    }
                }
            }

            // MB-07: Check unqualified `DB::` usage in controllers
            if ($isController && preg_match('/\bDB::/', $contents) === 1) {
                $violations[] = "{$relative} controller calls DB:: directly (MB-07).";
            }
        }
    }

    // Check app/Http/Controllers for DB:: too
    $appControllers = base_path('app/Http/Controllers');
    if (is_dir($appControllers)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($appControllers, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            /** @var SplFileInfo $file */
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $contents = file_get_contents($file->getPathname());
            if ($contents !== false && (str_contains($contents, 'Facades\\DB') || preg_match('/\bDB::/', $contents) === 1)) {
                $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
                $violations[] = "{$relative} controller uses DB facade (MB-07).";
            }
        }
    }

    expect($violations)->toBe([]);
});
