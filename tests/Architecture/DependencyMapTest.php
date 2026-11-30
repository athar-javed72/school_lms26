<?php

declare(strict_types=1);

it('ensures config/modules.php depends_on is acyclic and all module imports respect it', function (): void {
    /** @var array<string, array{folder: string, depends_on: list<string>}> $manifest */
    $manifest = config('modules');

    $folderToKey = [];
    foreach ($manifest as $key => $meta) {
        $folderToKey[$meta['folder']] = $key;
    }

    // 1. Validate depends_on keys exist and have no cycles (DFS)
    $state = []; // 0/unset = unvisited, 1 = visiting, 2 = visited
    $visit = function (string $node) use (&$visit, &$state, $manifest): void {
        if (($state[$node] ?? 0) === 1) {
            throw new RuntimeException("Circular dependency detected involving module [{$node}].");
        }
        if (($state[$node] ?? 0) === 2) {
            return;
        }
        $state[$node] = 1;
        foreach ($manifest[$node]['depends_on'] as $dep) {
            expect(array_key_exists($dep, $manifest))->toBeTrue("Unknown dependency [{$dep}] in module [{$node}].");
            $visit($dep);
        }
        $state[$node] = 2;
    };

    foreach (array_keys($manifest) as $moduleKey) {
        $visit($moduleKey);
    }

    // 2. Scan PHP files in every module for cross-module references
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

            // Match `use Modules\Target\...` and `\Modules\Target\...` outside string literals
            $tokens = token_get_all($contents);
            $count = count($tokens);

            for ($i = 0; $i < $count; $i++) {
                $token = $tokens[$i];
                if (! is_array($token)) {
                    continue;
                }

                if (in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
                    $fqn = ltrim($token[1], '\\');
                    if (preg_match('/^Modules\\\\([^\\\\]+)\\\\/', $fqn, $matches) === 1) {
                        $targetFolder = $matches[1];
                        $targetKey = $folderToKey[$targetFolder] ?? null;

                        if ($targetKey !== null && $targetKey !== $moduleKey && ! in_array($targetKey, $meta['depends_on'], true)) {
                            $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
                            $violations[] = "{$relative}:{$token[2]} references Modules\\{$targetFolder} ({$targetKey}), which is not in {$moduleKey}.depends_on";
                        }
                    }
                }
            }
        }
    }

    expect($violations)->toBe([]);
});
