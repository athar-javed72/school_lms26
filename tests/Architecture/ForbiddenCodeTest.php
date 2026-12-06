<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\FormRequest;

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

/**
 * Iterate all PHP files in the given directories.
 *
 * @param  list<string>  $directories
 * @return iterable<SplFileInfo>
 */
function iteratePhpFiles(array $directories): iterable
{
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
            if ($file->getExtension() === 'php') {
                yield $file;
            }
        }
    }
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

it('forbids property hooks and asymmetric visibility on Eloquent models', function (): void {
    $violations = [];

    foreach (iteratePhpFiles(['app', 'modules']) as $file) {
        $contents = file_get_contents($file->getPathname());
        if ($contents === false) {
            continue;
        }

        $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());

        if (preg_match('/\b(public|protected|private)\s+(get|set)\s+[A-Za-z_][A-Za-z0-9_]*\s*\{/', $contents) === 1) {
            if (preg_match('/\bextends\s+[\\\\\w]*Model\b/', $contents) === 1
                || preg_match('/\buse\s+[\\\\\w]*HasFactory\b/', $contents) === 1
                || str_contains($contents, 'Illuminate\\Database\\Eloquent\\Model')) {
                $violations[] = "{$relative} appears to use a property hook on an Eloquent model.";
            }
        }

        if (preg_match('/\b(public|protected|private)\s*\((public|protected|private)\s+/', $contents) === 1
            || preg_match('/\b(public|protected|private)\s+(public|protected|private)\s+(readonly\s+)?(string|int|float|bool|array|object|mixed|[A-Z\\\\][\\\\\w]*)\s+\$/', $contents) === 1) {
            if (preg_match('/\bextends\s+[\\\\\w]*Model\b/', $contents) === 1
                || str_contains($contents, 'Illuminate\\Database\\Eloquent\\Model')) {
                $violations[] = "{$relative} appears to use asymmetric visibility on an Eloquent model.";
            }
        }
    }

    expect($violations)->toBe([]);
});

it('forbids implicit nullable parameters', function (): void {
    $violations = [];

    foreach (iteratePhpFiles(['app', 'modules', 'config', 'database', 'routes', 'tests']) as $file) {
        if ($file->getPathname() === __FILE__) {
            continue;
        }

        $contents = file_get_contents($file->getPathname());
        if ($contents === false) {
            continue;
        }

        // Match "Type $name = null" without a leading "?" on the type (implicit nullable).
        if (preg_match_all(
            '/(?<![\?\\\\])\b([A-Z][A-Za-z0-9_\\\\]*|array|callable|iterable|object)\s+\$[A-Za-z_][A-Za-z0-9_]*\s*=\s*null\b/',
            $contents,
            $matches,
            PREG_OFFSET_CAPTURE,
        ) > 0) {
            foreach ($matches[0] as $match) {
                $snippet = $match[0];
                // Skip DocBlock / comment false positives by requiring the match is code-like.
                if (preg_match('/^\s*(\*|\/\/)/', $snippet) === 1) {
                    continue;
                }

                $line = substr_count(substr($contents, 0, $match[1]), "\n") + 1;
                $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
                $violations[] = "{$relative}:{$line} uses implicit nullable parameter [{$snippet}].";
            }
        }
    }

    expect($violations)->toBe([]);
});

it('forbids plain exists: validation rules in modules', function (): void {
    $violations = [];

    foreach (iteratePhpFiles(['modules']) as $file) {
        $contents = file_get_contents($file->getPathname());
        if ($contents === false) {
            continue;
        }

        $tokens = token_get_all($contents);
        foreach ($tokens as $token) {
            if (! is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
                continue;
            }

            $literal = substr($token[1], 1, -1);
            if (preg_match('/(?:^|\|)exists:/', $literal) === 1) {
                $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
                $violations[] = "{$relative}:{$token[2]} uses forbidden exists: validation rule (use TenantExists or BranchExists).";
            }
        }

        if (preg_match('/\bRule::exists\s*\(/', $contents) === 1) {
            $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
            $violations[] = "{$relative} uses forbidden Rule::exists() (use TenantExists or BranchExists).";
        }
    }

    expect($violations)->toBe([]);
});

it('requires Form Requests in modules with *_id or *_uuid rules to use TenantExists or BranchExists', function (): void {
    $violations = [];
    $requestDirs = glob(base_path('modules/*/Http/Requests'), GLOB_ONLYDIR) ?: [];

    foreach ($requestDirs as $dir) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            /** @var SplFileInfo $file */
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
            $normalized = str_replace(['/', '\\'], '\\', $relative);
            $class = preg_replace('/^modules\\\\/', 'Modules\\', $normalized);
            $class = preg_replace('/\.php$/', '', (string) $class);

            if (! is_string($class) || ! class_exists($class) || ! is_subclass_of($class, FormRequest::class)) {
                continue;
            }

            $refClass = new ReflectionClass($class);
            if ($refClass->isAbstract() || ! $refClass->hasMethod('rules')) {
                continue;
            }

            $refMethod = $refClass->getMethod('rules');
            if ($refMethod->getDeclaringClass()->getName() !== $class || $refMethod->getFileName() === false) {
                continue;
            }

            $lines = file($refMethod->getFileName());
            if ($lines === false) {
                continue;
            }

            $body = implode('', array_slice(
                $lines,
                $refMethod->getStartLine() - 1,
                $refMethod->getEndLine() - $refMethod->getStartLine() + 1,
            ));

            $tokens = token_get_all("<?php\n".$body);
            $count = count($tokens);

            for ($i = 0; $i < $count; $i++) {
                $token = $tokens[$i];
                if (! is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
                    continue;
                }

                $field = substr($token[1], 1, -1);
                if (preg_match('/(?:^|\.)[a-z0-9_]+_(?:id|uuid)$/', $field) !== 1) {
                    continue;
                }

                $next = $i + 1;
                while ($next < $count && is_array($tokens[$next]) && $tokens[$next][0] === T_WHITESPACE) {
                    $next++;
                }

                if ($next >= $count || ! is_array($tokens[$next]) || $tokens[$next][0] !== T_DOUBLE_ARROW) {
                    continue;
                }

                $depth = 0;
                $rhs = '';
                for ($j = $next + 1; $j < $count; $j++) {
                    $tok = $tokens[$j];
                    $text = is_array($tok) ? $tok[1] : $tok;

                    if ($depth === 0 && ($text === ',' || $text === ']')) {
                        break;
                    }

                    if ($text === '[' || $text === '(' || $text === '{') {
                        $depth++;
                    } elseif ($text === ']' || $text === ')' || $text === '}') {
                        $depth--;
                    }

                    $rhs .= $text;
                }

                if (preg_match('/\b(?:TenantExists|BranchExists|tenantExists|branchExists)\b/', $rhs) !== 1) {
                    $violations[] = "{$relative} field [{$field}] must use TenantExists or BranchExists.";
                }
            }
        }
    }

    expect($violations)->toBe([]);
});

it('forbids DB::table outside Queries directories', function (): void {
    $violations = [];

    foreach (iteratePhpFiles(['app', 'modules']) as $file) {
        $normalized = str_replace('\\', '/', $file->getPathname());
        if (str_contains($normalized, '/Queries/')) {
            continue;
        }

        $contents = file_get_contents($file->getPathname());
        if ($contents === false) {
            continue;
        }

        if (preg_match('/\bDB::table\s*\(/', $contents) === 1) {
            $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
            $violations[] = "{$relative} calls DB::table() outside Queries/.";
        }
    }

    expect($violations)->toBe([]);
});
