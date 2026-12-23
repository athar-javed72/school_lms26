<?php

declare(strict_types=1);

it('enforces repository root allowlist (no stray committed scratch files)', function (): void {
    $rootPath = base_path();

    // Intentionally strict: only allow folders/files from Master §4 plus the standard Laravel/tooling entries
    // that are present in this repo. Scratch/coverage artifacts must fail here if accidentally committed.
    $allowed = [
        '.dockerignore',
        '.editorconfig',
        '.env',
        '.env.example',
        '.env.testing',
        '.gitattributes',
        '.gitignore',
        '.gitleaksignore',
        '.github',
        // Laravel + Darsora layer roots
        'app',
        'artisan',
        'bootstrap',
        'composer.json',
        'composer.lock',
        'config',
        'database',
        'deploy',
        'docs',
        'lang',
        'modules',
        'public',
        'resources',
        'routes',
        'scripts',
        'storage',
        'tests',
        'tools',
        // CI-created dirs (composer/npm)
        'node_modules',
        'vendor',
        // Tooling config files
        'package.json',
        'package-lock.json',
        'phpstan.neon',
        'phpunit.browser.xml',
        'phpunit.xml',
        'pint.json',
        'README.md',
        'vite.config.js',
        // Common runtime caches that may exist during arch runs.
        '.phpunit.cache',
        '.phpunit.result.cache',
    ];

    $ignore = ['.', '..', '.git'];
    $violations = [];

    foreach (new DirectoryIterator($rootPath) as $entry) {
        if ($entry->isDot()) {
            continue;
        }

        $name = $entry->getFilename();
        if (in_array($name, $ignore, true)) {
            continue;
        }

        if (! in_array($name, $allowed, true)) {
            $violations[] = $name;
        }
    }

    expect($violations)->toBe([]);
});
