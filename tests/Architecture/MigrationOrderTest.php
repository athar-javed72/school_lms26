<?php

declare(strict_types=1);

it('ensures migrations never reference a table created by a later migration', function (): void {
    $files = [];

    $collect = static function (string $dir) use (&$files): void {
        if (! is_dir($dir)) {
            return;
        }
        foreach (new DirectoryIterator($dir) as $entry) {
            if ($entry->isDot() || $entry->getExtension() !== 'php') {
                continue;
            }
            $files[$entry->getFilename()] = $entry->getPathname();
        }
    };

    $collect(database_path('migrations'));

    /** @var array<string, array{folder: string}> $manifest */
    $manifest = config('modules');
    foreach ($manifest as $meta) {
        $collect(base_path('modules'.DIRECTORY_SEPARATOR.$meta['folder'].DIRECTORY_SEPARATOR.'Database'.DIRECTORY_SEPARATOR.'Migrations'));
    }

    ksort($files, SORT_STRING);

    $createdTables = [];
    $violations = [];

    foreach ($files as $filename => $path) {
        $contents = file_get_contents($path);
        if ($contents === false) {
            continue;
        }

        // Only inspect the up() method if present, to avoid false positives in down()
        $upBody = $contents;
        if (preg_match('/function\s+up\s*\([^)]*\)\s*(?::\s*void)?\s*\{(.*?)function\s+down\s*\(/s', $contents, $upMatch) === 1) {
            $upBody = $upMatch[1];
        }

        $tablesCreatedHere = [];
        if (preg_match_all('/Schema::create\(\s*[\'"]([a-z0-9_]+)[\'"]/', $upBody, $createMatches) > 0) {
            foreach ($createMatches[1] as $created) {
                $tablesCreatedHere[] = $created;
                $createdTables[$created] = true;
            }
        }

        // Check Schema::table('target', ...)
        if (preg_match_all('/Schema::table\(\s*[\'"]([a-z0-9_]+)[\'"]/', $upBody, $alterMatches) > 0) {
            foreach ($alterMatches[1] as $target) {
                if (! isset($createdTables[$target])) {
                    $violations[] = "{$filename} alters table [{$target}] before it is created.";
                }
            }
        }

        // Check ->on('target') and ->constrained('target')
        if (preg_match_all('/->(?:on|constrained)\(\s*[\'"]([a-z0-9_]+)[\'"]\s*\)/', $upBody, $fkMatches) > 0) {
            foreach ($fkMatches[1] as $referenced) {
                if (! isset($createdTables[$referenced]) && ! in_array($referenced, $tablesCreatedHere, true)) {
                    $violations[] = "{$filename} references table [{$referenced}] before it is created.";
                }
            }
        }
    }

    expect($violations)->toBe([]);
});
