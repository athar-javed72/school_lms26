<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Core\Database\Schema\BlueprintMacros;

return new class extends Migration
{
    /**
     * @var array<string, string>
     */
    private const M01_TENANT_TABLES = [
        'institutions' => 'ins',
        'branches' => 'brn',
        'branch_bank_accounts' => 'bba',
        'departments' => 'dpt',
        'shifts' => 'shf',
        'rooms' => 'rom',
    ];

    public function up(): void
    {
        foreach (self::M01_TENANT_TABLES as $table => $alias) {
            BlueprintMacros::addTenantForeigns($table, $alias, [
                'created_by' => 'users',
                'updated_by' => 'users',
                'deleted_by' => 'users',
            ]);
        }

        Schema::table('institutions', function (Blueprint $table): void {
            $table->tenantForeign('logo_file_id', 'stored_files', 'ins', 'logo');
        });

        Schema::table('organizations', function (Blueprint $table): void {
            $table->foreign('logo_file_id', 'fk_org_logo')
                ->references('id')
                ->on('stored_files')
                ->restrictOnDelete();
        });

        Schema::table('organization_modules', function (Blueprint $table): void {
            $table->foreign('granted_by', 'fk_omd_granted_by')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });

        Schema::table('platform_announcements', function (Blueprint $table): void {
            $table->foreign('created_by', 'fk_pan_crby')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('platform_announcements', function (Blueprint $table): void {
            $table->dropForeign('fk_pan_crby');
        });

        Schema::table('organization_modules', function (Blueprint $table): void {
            $table->dropForeign('fk_omd_granted_by');
        });

        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropForeign('fk_org_logo');
        });

        Schema::table('institutions', function (Blueprint $table): void {
            $table->dropForeign('fk_ins_logo');
        });

        foreach (array_reverse(self::M01_TENANT_TABLES, true) as $table => $alias) {
            Schema::table($table, function (Blueprint $blueprint) use ($alias): void {
                $blueprint->dropForeign(BlueprintMacros::indexName('fk', $alias, 'dlby'));
                $blueprint->dropForeign(BlueprintMacros::indexName('fk', $alias, 'upby'));
                $blueprint->dropForeign(BlueprintMacros::indexName('fk', $alias, 'crby'));
            });
        }
    }
};
