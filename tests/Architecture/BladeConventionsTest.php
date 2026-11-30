<?php

declare(strict_types=1);

/**
 * @return list<SplFileInfo>
 */
function collectBladeFiles(): array
{
    $paths = [resource_path('views')];

    foreach (glob(base_path('modules/*/resources/views'), GLOB_ONLYDIR) ?: [] as $moduleViews) {
        $paths[] = $moduleViews;
    }

    $files = [];
    foreach ($paths as $dir) {
        if (! is_dir($dir)) {
            continue;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            /** @var SplFileInfo $file */
            if (str_ends_with($file->getFilename(), '.blade.php')) {
                $files[] = $file;
            }
        }
    }

    return $files;
}

it('forbids physical direction utilities, raw unescaped output, HEX colours, and inline style colour in Blade files', function (): void {
    $physicalPattern = '/(?<![a-z0-9-])(?:ml|mr|pl|pr|left|right|text-left|text-right|rounded-l|rounded-r|border-l|border-r)-[a-z0-9\[\].\/]+/';
    $hexPattern = '/(?<!&)#(?:[0-9a-fA-F]{6}|[0-9a-fA-F]{3}|[0-9a-fA-F]{8})\b/';
    $inlineStyleColorPattern = '/style\s*=\s*["\'][^"\']*color/i';
    $sanitizerAllowlist = ['clean_rich_text(', 'sanitize_html('];

    $violations = [];

    foreach (collectBladeFiles() as $file) {
        $contents = file_get_contents($file->getPathname());
        if ($contents === false) {
            continue;
        }

        $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
        $lines = preg_split("/\r\n|\n|\r/", $contents) ?: [];

        foreach ($lines as $index => $line) {
            $lineNo = $index + 1;

            if (preg_match($physicalPattern, $line, $m) === 1) {
                $violations[] = "{$relative}:{$lineNo} uses physical utility [{$m[0]}].";
            }

            if (preg_match($hexPattern, $line, $m) === 1) {
                $violations[] = "{$relative}:{$lineNo} contains HEX literal [{$m[0]}].";
            }

            if (preg_match($inlineStyleColorPattern, $line) === 1) {
                $violations[] = "{$relative}:{$lineNo} contains inline style color.";
            }

            if (preg_match('/\{!!\s*(.+?)\s*!!\}/', $line, $m) === 1) {
                $expr = $m[1];
                $allowed = false;
                foreach ($sanitizerAllowlist as $fn) {
                    if (str_contains($expr, $fn)) {
                        $allowed = true;
                        break;
                    }
                }
                if (! $allowed) {
                    $violations[] = "{$relative}:{$lineNo} uses unallowlisted {!! !!}: [{$expr}].";
                }
            }
        }
    }

    expect($violations)->toBe([]);
});
