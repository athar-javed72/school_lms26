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

it('forbids debug helpers and json_validate in app, modules, config, and routes', function (): void {
    $violations = findForbiddenFunctionCalls(
        ['app', 'modules', 'config', 'routes'],
        ['dd', 'dump', 'ray', 'var_dump', 'json_validate'],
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

it('forbids #[\\Override] attribute until UG-1', function (): void {
    $violations = [];

    foreach (iteratePhpFiles(['app', 'modules', 'config', 'database', 'routes', 'tests']) as $file) {
        if ($file->getPathname() === __FILE__) {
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
            if (! is_array($token) || $token[0] !== T_ATTRIBUTE) {
                continue;
            }

            $attrText = '';
            for ($j = $i + 1; $j < $count; $j++) {
                if ($tokens[$j] === ']') {
                    break;
                }
                $attrText .= is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
            }

            if (preg_match('/(?:^|\\\\|,)Override\b/', $attrText) === 1) {
                $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
                $violations[] = "{$relative}:{$token[2]} uses #[\\Override] before UG-1.";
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
