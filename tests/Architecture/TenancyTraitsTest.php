<?php

declare(strict_types=1);

use Illuminate\Support\Str;

it('ensures every model whose table has organization_id uses BelongsToOrganization', function (): void {
    /** @var array<string, array{folder: string}> $manifest */
    $manifest = config('modules');
    $violations = [];

    $belongsToOrgTrait = 'Modules\\Core\\Tenancy\\BelongsToOrganization';
    $belongsToBranchTrait = 'Modules\\Core\\Tenancy\\BelongsToBranch';

    // D04 4.4 Platform per-tenant tables carry organization_id without OrganizationScope.
    $platformPerTenantTables = [
        'organization_domains',
        'organization_subscriptions',
        'organization_modules',
        'usage_counters',
        'support_access_grants',
    ];

    foreach ($manifest as $meta) {
        $migrationsDir = base_path('modules'.DIRECTORY_SEPARATOR.$meta['folder'].DIRECTORY_SEPARATOR.'Database'.DIRECTORY_SEPARATOR.'Migrations');
        if (! is_dir($migrationsDir)) {
            continue;
        }

        foreach (new DirectoryIterator($migrationsDir) as $file) {
            if ($file->isDot() || $file->getExtension() !== 'php') {
                continue;
            }

            $contents = file_get_contents($file->getPathname());
            if ($contents === false) {
                continue;
            }

            if (preg_match('/Schema::create\(\s*[\'"]([a-z0-9_]+)[\'"]/', $contents, $match) !== 1) {
                continue;
            }

            $table = $match[1];
            if ($meta['folder'] === 'Platform' && in_array($table, $platformPerTenantTables, true)) {
                continue;
            }

            $hasTenantMacro = str_contains($contents, '->tenantColumns(') || str_contains($contents, '->tenantChildColumns(');
            $hasOrgColumn = $hasTenantMacro || preg_match('/->(?:unsignedBigInteger|foreignId)\(\s*[\'"]organization_id[\'"]\s*\)(?!.*->nullable\(\))/', $contents) === 1;

            if (! $hasOrgColumn) {
                continue;
            }

            $modelClass = 'Modules\\'.$meta['folder'].'\\Models\\'.Str::studly(Str::singular($table));
            if (! class_exists($modelClass)) {
                continue;
            }

            $traits = class_uses_recursive($modelClass);

            if (! in_array($belongsToOrgTrait, $traits, true)) {
                $violations[] = "{$modelClass} (table {$table}) must use {$belongsToOrgTrait}.";
            }

            $hasBranchMacro = str_contains($contents, '->branchColumns(');
            $hasBranchColumn = $hasBranchMacro || preg_match('/->(?:unsignedBigInteger|foreignId)\(\s*[\'"]branch_id[\'"]\s*\)(?!.*->nullable\(\))/', $contents) === 1;

            if ($hasBranchColumn && ! in_array($belongsToBranchTrait, $traits, true)) {
                $violations[] = "{$modelClass} (table {$table}) must use {$belongsToBranchTrait}.";
            }
        }
    }

    expect($violations)->toBe([]);
});
