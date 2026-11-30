<?php

declare(strict_types=1);

/**
 * Scan PHP files under the given directories for forbidden function calls.
 *
 * @param  list<string>  $directories
 * @param  list<string>  $functions
 * @return list<string>
 */
function findForbiddenFunctionCalls(array $directories, array $functions): array
{
    $violations = [];
    $targets = array_map('strtolower', $functions);

    foreach ($directories as $directory) {
        $fullPath = base_path($directory);
        if (! is_dir($fullPath)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($fullPath, FilesystemIterator::SKIP_DOTS)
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

            $tokens = token_get_all($contents);
            $count = count($tokens);

            for ($i = 0; $i < $count; $i++) {
                $token = $tokens[$i];
                if (! is_array($token) || $token[0] !== T_STRING) {
                    continue;
                }

                $name = strtolower($token[1]);
                if (! in_array($name, $targets, true)) {
                    continue;
                }

                // Skip method/static calls (->dump(), ::dump()) and function declarations.
                $prev = $i - 1;
                while ($prev >= 0 && is_array($tokens[$prev]) && $tokens[$prev][0] === T_WHITESPACE) {
                    $prev--;
                }
                if ($prev >= 0 && is_array($tokens[$prev]) && in_array($tokens[$prev][0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) {
                    continue;
                }

                $next = $i + 1;
                while ($next < $count && is_array($tokens[$next]) && $tokens[$next][0] === T_WHITESPACE) {
                    $next++;
                }
                if ($next < $count && $tokens[$next] === '(') {
                    $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
                    $violations[] = "{$relative}:{$token[2]} calls {$token[1]}()";
                }
            }
        }
    }

    return $violations;
}

it('forbids debug helpers in app, modules, config, and routes', function (): void {
    $violations = findForbiddenFunctionCalls(
        ['app', 'modules', 'config', 'routes'],
        ['dd', 'dump', 'ray', 'var_dump'],
    );

    expect($violations)->toBe([]);
});

it('forbids env() outside config', function (): void {
    $violations = findForbiddenFunctionCalls(
        ['app', 'modules', 'database', 'routes'],
        ['env'],
    );

    expect($violations)->toBe([]);
});
