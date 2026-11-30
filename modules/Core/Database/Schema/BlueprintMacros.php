<?php

declare(strict_types=1);

namespace Modules\Core\Database\Schema;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class BlueprintMacros
{
    public static function register(): void
    {
        if (! Blueprint::hasMacro('datetimes')) {
            Blueprint::macro('datetimes', function (): void {
                /** @var Blueprint $this */
                $this->dateTime('created_at')->nullable();
                $this->dateTime('updated_at')->nullable();
            });
        }

        if (! Blueprint::hasMacro('publicUlid')) {
            Blueprint::macro('publicUlid', function (string $alias): ColumnDefinition {
                /** @var Blueprint $this */
                return $this->char('uuid', 26)
                    ->unique(BlueprintMacros::indexName('uq', $alias, 'uuid'));
            });
        }

        if (! Blueprint::hasMacro('money')) {
            Blueprint::macro('money', function (string $name, bool $nullable = false): ColumnDefinition {
                /** @var Blueprint $this */
                $column = $this->decimal($name, 15, 2);

                if ($nullable) {
                    $column->nullable();
                }

                return $column;
            });
        }

        if (! Blueprint::hasMacro('tenantForeign')) {
            Blueprint::macro('tenantForeign', function (
                string $column,
                string $table,
                string $alias,
                ?string $suffix = null,
            ): void {
                /** @var Blueprint $this */
                $fkSuffix = $suffix ?? Str::replaceEnd('_id', '', $column);

                $this->foreign(['organization_id', $column], BlueprintMacros::indexName('fk', $alias, $fkSuffix))
                    ->references(['organization_id', 'id'])
                    ->on($table)
                    ->restrictOnDelete();
            });
        }

        if (! Blueprint::hasMacro('auditColumns')) {
            Blueprint::macro('auditColumns', function (string $alias, bool $withUserForeignKeys = true): void {
                /** @var Blueprint $this */
                $this->unsignedBigInteger('created_by')->nullable();
                $this->unsignedBigInteger('updated_by')->nullable();

                if ($withUserForeignKeys) {
                    $this->tenantForeign('created_by', 'users', $alias, 'crby');
                    $this->tenantForeign('updated_by', 'users', $alias, 'upby');
                }
            });
        }

        if (! Blueprint::hasMacro('softDeletesWithUser')) {
            Blueprint::macro('softDeletesWithUser', function (string $alias, bool $withUserForeignKeys = true): void {
                /** @var Blueprint $this */
                $this->dateTime('deleted_at')->nullable();
                $this->unsignedBigInteger('deleted_by')->nullable();

                if ($withUserForeignKeys) {
                    $this->tenantForeign('deleted_by', 'users', $alias, 'dlby');
                }
            });
        }

        if (! Blueprint::hasMacro('tenantColumns')) {
            Blueprint::macro('tenantColumns', function (
                string $alias,
                bool $withUserForeignKeys = true,
                bool $withOrgForeignKey = true,
            ): void {
                /** @var Blueprint $this */
                $this->id();
                $this->publicUlid($alias);
                $this->unsignedBigInteger('organization_id');
                $this->unique(['organization_id', 'id'], BlueprintMacros::indexName('uq', $alias, 'org_id'));

                if ($withOrgForeignKey) {
                    $this->foreign('organization_id', BlueprintMacros::indexName('fk', $alias, 'org'))
                        ->references('id')
                        ->on('organizations')
                        ->restrictOnDelete();
                }

                $this->auditColumns($alias, $withUserForeignKeys);
                $this->datetimes();
            });
        }

        if (! Blueprint::hasMacro('tenantChildColumns')) {
            Blueprint::macro('tenantChildColumns', function (
                string $alias,
                bool $withUserForeignKeys = true,
                bool $withOrgForeignKey = true,
            ): void {
                /** @var Blueprint $this */
                $this->id();
                $this->unsignedBigInteger('organization_id');
                $this->unique(['organization_id', 'id'], BlueprintMacros::indexName('uq', $alias, 'org_id'));

                if ($withOrgForeignKey) {
                    $this->foreign('organization_id', BlueprintMacros::indexName('fk', $alias, 'org'))
                        ->references('id')
                        ->on('organizations')
                        ->restrictOnDelete();
                }

                $this->auditColumns($alias, $withUserForeignKeys);
                $this->datetimes();
            });
        }

        if (! Blueprint::hasMacro('branchColumns')) {
            Blueprint::macro('branchColumns', function (string $alias, bool $withBranchForeignKey = true): void {
                /** @var Blueprint $this */
                $this->unsignedBigInteger('branch_id');
                $this->index(['organization_id', 'branch_id'], BlueprintMacros::indexName('ix', $alias, 'org_branch'));

                if ($withBranchForeignKey) {
                    $this->tenantForeign('branch_id', 'branches', $alias, 'branch');
                }
            });
        }

        if (! Blueprint::hasMacro('activeMarker')) {
            Blueprint::macro('activeMarker', function (
                string $condition = 'is_active = 1',
                string $column = 'active_marker',
            ): ColumnDefinition {
                /** @var Blueprint $this */
                return $this->tinyInteger($column)
                    ->storedAs("IF({$condition}, 1, NULL)")
                    ->nullable();
            });
        }

        if (! Blueprint::hasMacro('keyColumn')) {
            Blueprint::macro('keyColumn', function (string $source, ?string $name = null): ColumnDefinition {
                /** @var Blueprint $this */
                $columnName = $name ?? (
                    Str::endsWith($source, '_id')
                        ? Str::replaceEnd('_id', '_key', $source)
                        : "{$source}_key"
                );

                return $this->unsignedBigInteger($columnName)
                    ->storedAs("IFNULL({$source}, 0)");
            });
        }

        if (! Blueprint::hasMacro('addTenantForeigns')) {
            /**
             * @param  array<string, string>  $foreigns  Map of column => referenced table
             */
            Blueprint::macro('addTenantForeigns', function (string $alias, array $foreigns = [
                'created_by' => 'users',
                'updated_by' => 'users',
            ]): void {
                /** @var Blueprint $blueprint */
                $blueprint = $this;

                foreach ($foreigns as $column => $targetTable) {
                    if ($column === 'organization_id' && $targetTable === 'organizations') {
                        $blueprint->foreign('organization_id', BlueprintMacros::indexName('fk', $alias, 'org'))
                            ->references('id')
                            ->on('organizations')
                            ->restrictOnDelete();

                        continue;
                    }

                    $suffix = match ($column) {
                        'created_by' => 'crby',
                        'updated_by' => 'upby',
                        'deleted_by' => 'dlby',
                        'branch_id' => 'branch',
                        default => null,
                    };

                    $blueprint->tenantForeign($column, $targetTable, $alias, $suffix);
                }
            });
        }
    }

    /**
     * Add deferred tenant foreign keys to an existing table in a later migration batch.
     *
     * @param  array<string, string>  $foreigns  Map of column => referenced table
     */
    public static function addTenantForeigns(
        string $table,
        string $alias,
        array $foreigns = [
            'created_by' => 'users',
            'updated_by' => 'users',
        ],
    ): void {
        Schema::table($table, function (Blueprint $blueprint) use ($alias, $foreigns): void {
            $blueprint->addTenantForeigns($alias, $foreigns);
        });
    }

    public static function indexName(string $prefix, string $alias, string $suffix): string
    {
        $name = "{$prefix}_{$alias}_{$suffix}";

        if (strlen($name) > 64) {
            throw new InvalidArgumentException("Identifier [{$name}] exceeds MySQL 64-character limit (DEC-93).");
        }

        return $name;
    }
}
