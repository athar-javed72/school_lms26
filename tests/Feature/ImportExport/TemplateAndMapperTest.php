<?php

declare(strict_types=1);

use Modules\Identity\Contributions\UsersImportDefinition;
use Modules\ImportExport\Services\ColumnMapper;
use Modules\ImportExport\Services\ImportRegistry;
use Modules\ImportExport\Services\TemplateBuilder;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

it('builds xlsx import templates with English and Urdu headers, hidden key row, dropdowns, and bilingual instructions', function (): void {
    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    inTenant($fixture->orgA, function (): void {
        $definition = app(ImportRegistry::class)->get('users');
        expect($definition)->toBeInstanceOf(UsersImportDefinition::class);

        $builder = app(TemplateBuilder::class);

        foreach (['en' => 'Full name', 'ur' => 'پورا نام'] as $locale => $expectedFirstHeader) {
            $bytes = $builder->build($definition, $locale);
            $path = tempnam(sys_get_temp_dir(), 'tpl_');
            file_put_contents($path, $bytes);

            try {
                $spreadsheet = IOFactory::load($path);
                $dataSheet = $spreadsheet->getSheet(0);
                $instructionsSheet = $spreadsheet->getSheet(1);

                expect($dataSheet->getCell('A1')->getValue())->toBe($expectedFirstHeader)
                    ->and($dataSheet->getCell('A2')->getValue())->toBe('name')
                    ->and($dataSheet->getRowDimension(2)->getVisible())->toBeFalse()
                    ->and($instructionsSheet->getTitle())->toBe('Instructions')
                    ->and($instructionsSheet->getCell('B2')->getValue())->toBe('Full name')
                    ->and($instructionsSheet->getCell('C2')->getValue())->toBe('پورا نام');

                // role_slug is column F (index 5) -> dropdown validation present
                $validation = $dataSheet->getCell('F3')->getDataValidation();
                expect($validation->getType())->toBe(DataValidation::TYPE_LIST)
                    ->and($validation->getShowDropDown())->toBeTrue();

                $spreadsheet->disconnectWorksheets();
            } finally {
                @unlink($path);
            }
        }
    });
});

it('auto-maps English and Urdu headers, uses hidden key rows, and reuses saved mappings', function (): void {
    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    inTenant($fixture->orgA, function (): void {
        $definition = app(ImportRegistry::class)->get('users');
        $mapper = app(ColumnMapper::class);

        $enMap = $mapper->autoMap($definition, ['Full name', 'Mobile', 'Email', 'Initial role slug', 'Unknown col']);
        expect($enMap['Full name'])->toBe('name')
            ->and($enMap['Mobile'])->toBe('mobile')
            ->and($enMap['Email'])->toBe('email')
            ->and($enMap['Initial role slug'])->toBe('role_slug')
            ->and($enMap['Unknown col'])->toBeNull();

        $urMap = $mapper->autoMap($definition, ['پورا نام', 'موبائل نمبر', 'ای میل', 'شاخ کوڈ']);
        expect($urMap['پورا نام'])->toBe('name')
            ->and($urMap['موبائل نمبر'])->toBe('mobile')
            ->and($urMap['ای میل'])->toBe('email')
            ->and($urMap['شاخ کوڈ'])->toBe('branch_code');

        $savedMap = $mapper->autoMap(
            $definition,
            ['Staff Member', 'Cell'],
            null,
            ['Staff Member' => 'name', 'Cell' => 'mobile'],
        );
        expect($savedMap['Staff Member'])->toBe('name')
            ->and($savedMap['Cell'])->toBe('mobile');

        expect($mapper->missingRequiredColumns($definition, ['Cell' => 'mobile']))->toBe(['name'])
            ->and($mapper->missingRequiredColumns($definition, ['Staff Member' => 'name']))->toBe([]);
    });
});
