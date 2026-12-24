<?php

declare(strict_types=1);

use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\ImportExport\Services\FormulaGuard;
use Modules\ImportExport\Services\SpreadsheetSecurityGuard;
use Tests\TestCase;

uses(TestCase::class);

it('prefixes strings starting with formula trigger characters with an apostrophe', function (): void {
    expect(FormulaGuard::escape('=SUM(A1:A2)'))->toBe("'=SUM(A1:A2)")
        ->and(FormulaGuard::escape('+923001234567'))->toBe("'+923001234567")
        ->and(FormulaGuard::escape('-10+5'))->toBe("'-10+5")
        ->and(FormulaGuard::escape('@cmd|"/c calc"'))->toBe("'@cmd|\"/c calc\"")
        ->and(FormulaGuard::escape('  =1+1'))->toBe("'  =1+1")
        ->and(FormulaGuard::escape("\tfoo"))->toBe("'\tfoo")
        ->and(FormulaGuard::escape("\rfoo"))->toBe("'\rfoo")
        ->and(FormulaGuard::escape('Normal text'))->toBe('Normal text')
        ->and(FormulaGuard::escape(42))->toBe(42)
        ->and(FormulaGuard::escape(null))->toBeNull();
});

it('rejects macro-enabled extensions and xlsx archives containing macros, external links, or doctype declarations', function (): void {
    $guard = new SpreadsheetSecurityGuard;

    $xlsm = tempnam(sys_get_temp_dir(), 'imx_');
    file_put_contents($xlsm, 'dummy');
    expect(fn () => $guard->assertSafe($xlsm, 'xlsm'))->toThrow(DomainRuleViolation::class);
    @unlink($xlsm);

    $makeZip = static function (array $entries): string {
        $path = tempnam(sys_get_temp_dir(), 'imx_zip_');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $path;
    };

    $macroZip = $makeZip([
        '[Content_Types].xml' => '<Types></Types>',
        'xl/vbaProject.bin' => 'macro',
    ]);
    expect(fn () => $guard->assertSafe($macroZip, 'xlsx'))->toThrow(DomainRuleViolation::class);
    @unlink($macroZip);

    $extLinkZip = $makeZip([
        '[Content_Types].xml' => '<Types></Types>',
        'xl/externalLinks/externalLink1.xml' => '<externalLink/>',
    ]);
    expect(fn () => $guard->assertSafe($extLinkZip, 'xlsx'))->toThrow(DomainRuleViolation::class);
    @unlink($extLinkZip);

    $extRelsZip = $makeZip([
        '[Content_Types].xml' => '<Types></Types>',
        'xl/worksheets/_rels/sheet1.xml.rels' => '<Relationships><Relationship Target="https://evil.example" TargetMode="External"/></Relationships>',
    ]);
    expect(fn () => $guard->assertSafe($extRelsZip, 'xlsx'))->toThrow(DomainRuleViolation::class);
    @unlink($extRelsZip);

    $xxeZip = $makeZip([
        '[Content_Types].xml' => '<!DOCTYPE foo><Types></Types>',
    ]);
    expect(fn () => $guard->assertSafe($xxeZip, 'xlsx'))->toThrow(DomainRuleViolation::class);
    @unlink($xxeZip);

    $csvNull = tempnam(sys_get_temp_dir(), 'imx_csv_');
    file_put_contents($csvNull, "name,email\nAli\0,ali@example.com\n");
    expect(fn () => $guard->assertSafe($csvNull, 'csv'))->toThrow(DomainRuleViolation::class);
    @unlink($csvNull);
});
