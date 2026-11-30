<?php

declare(strict_types=1);

use Illuminate\Support\Arr;

it('ensures every English translation key has an Urdu translation key', function (): void {
    $roots = [
        'root' => base_path('lang'),
    ];

    /** @var array<string, array{folder: string}> $manifest */
    $manifest = config('modules');
    foreach ($manifest as $key => $meta) {
        $moduleLang = base_path('modules'.DIRECTORY_SEPARATOR.$meta['folder'].DIRECTORY_SEPARATOR.'lang');
        if (is_dir($moduleLang)) {
            $roots[$key] = $moduleLang;
        }
    }

    $violations = [];

    foreach ($roots as $scope => $langRoot) {
        $enDir = $langRoot.DIRECTORY_SEPARATOR.'en';
        $urDir = $langRoot.DIRECTORY_SEPARATOR.'ur';

        if (! is_dir($enDir)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($enDir, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            /** @var SplFileInfo $file */
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relativeFile = str_replace($enDir.DIRECTORY_SEPARATOR, '', $file->getPathname());
            $urFile = $urDir.DIRECTORY_SEPARATOR.$relativeFile;

            if (! is_file($urFile)) {
                $violations[] = "[{$scope}] missing Urdu translation file [ur/{$relativeFile}].";

                continue;
            }

            /** @var array<string, mixed> $enTranslations */
            $enTranslations = require $file->getPathname();
            /** @var array<string, mixed> $urTranslations */
            $urTranslations = require $urFile;

            $enFlat = Arr::dot($enTranslations);
            $urFlat = Arr::dot($urTranslations);

            foreach ($enFlat as $key => $value) {
                if (! array_key_exists($key, $urFlat) || $urFlat[$key] === '') {
                    $violations[] = "[{$scope}/{$relativeFile}] missing Urdu key [{$key}].";
                }
            }
        }
    }

    expect($violations)->toBe([]);
});
