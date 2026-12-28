<?php

declare(strict_types=1);

/**
 * Seed ms04demo for P02.4 local screenshots and P02.3 SCR-IMX-003 re-capture.
 * Prints JSON: { host, owner_email, template_uuid, issued_uuid, import_job_uuid }
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use Modules\Core\Enums\FilePurpose;
use Modules\Core\Enums\FileScanStatus;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Models\FileAttachment;
use Modules\Core\Models\StoredFile;
use Modules\Core\Tenancy\Tenancy;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Enums\DocumentOrientation;
use Modules\Document\Enums\IssuedDocumentStatus;
use Modules\Document\Enums\PdfPaperPreset;
use Modules\Document\Models\DocumentTemplate;
use Modules\Document\Models\IssuedDocument;
use Modules\Identity\Actions\SeedRoleTemplatesForOrganization;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\ImportExport\Enums\ImportJobRowStatus;
use Modules\ImportExport\Enums\ImportJobStatus;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Models\ImportJobRow;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Organization;
use Modules\Platform\Database\Seeders\PlanSeeder;
use Modules\Platform\Enums\SubscriptionStatus;
use Modules\Platform\Models\OrganizationDomain;
use Modules\Platform\Models\OrganizationSubscription;
use Modules\Platform\Models\Plan;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

Artisan::call('identity:sync-permissions');
(new PlanSeeder)->run();

$domain = OrganizationDomain::query()->where('domain', 'ms04demo.darsora.test')->first();
if ($domain === null) {
    $org = Organization::factory()->create([
        'slug' => 'ms04demo',
        'legal_name' => 'MS04 Academy',
        'display_name' => 'MS04 Academy',
        'display_name_ur' => 'ایم ایس 04 اکیڈمی',
        'timezone' => 'Asia/Karachi',
        'default_locale' => 'en',
    ]);

    OrganizationDomain::factory()->create([
        'organization_id' => $org->id,
        'domain' => 'ms04demo.darsora.test',
        'is_primary' => true,
    ]);

    $plan = Plan::query()->where('code', 'enterprise')->first()
        ?? Plan::query()->orderBy('id')->firstOrFail();

    OrganizationSubscription::query()->create([
        'organization_id' => $org->id,
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Active,
        'starts_on' => now()->toDateString(),
        'ends_on' => null,
    ]);
} else {
    /** @var Organization $org */
    $org = Organization::query()->findOrFail($domain->organization_id);
}

Tenancy::actAs($org);
app(SeedRoleTemplatesForOrganization::class)->execute($org);
Artisan::call('identity:sync-permissions');
Tenancy::actAs($org);

$branch = Branch::query()->orderBy('id')->first();
if ($branch === null) {
    $institution = Institution::factory()->create([
        'name' => 'MS04 Main Campus',
        'name_ur' => 'ایم ایس 04 مین کیمپس',
    ]);
    $branch = Branch::factory()->forInstitution($institution)->create([
        'code' => 'MS04-B1',
        'name' => 'MS04 Branch 1',
    ]);
} else {
    $institution = Institution::query()->findOrFail($branch->institution_id);
}

Tenancy::actAs($org, $branch);

$encrypter = Fortify::currentEncrypter();
$email = 'owner.ms04@darsora.test';
$owner = User::query()->where('email', $email)->first();

if (! $owner instanceof User) {
    $owner = User::factory()->inOrganization((int) $org->id)->create([
        'name' => 'MS04 Owner',
        'email' => $email,
        'mobile_e164' => '+923001112233',
        'password' => 'Password123!',
        'locale' => 'en',
        'must_change_password' => false,
        'preferred_branch_id' => $branch->id,
    ]);
}

$owner->forceFill([
    'password' => 'Password123!',
    'locale' => 'en',
    'must_change_password' => false,
    'preferred_branch_id' => $branch->id,
    'two_factor_secret' => $encrypter->encrypt('JBSWY3DPEHPK3PXP'),
    'two_factor_recovery_codes' => $encrypter->encrypt(json_encode(['MS04OWNER1'], JSON_THROW_ON_ERROR)),
    'two_factor_confirmed_at' => now(),
])->save();

$ownerRole = Role::query()->where('slug', 'org_owner')->firstOrFail();
$exists = UserRoleAssignment::query()
    ->where('user_id', $owner->id)
    ->where('role_id', $ownerRole->id)
    ->whereNull('ends_on')
    ->exists();

if (! $exists) {
    UserRoleAssignment::query()->create([
        'user_id' => $owner->id,
        'role_id' => $ownerRole->id,
        'scope_type' => ScopeType::Organization,
        'scope_id' => null,
        'visibility' => null,
        'starts_on' => now()->toDateString(),
        'ends_on' => null,
        'assigned_by' => $owner->id,
        'reason' => 'P02.4 screenshot seed',
        'created_by' => $owner->id,
        'updated_by' => $owner->id,
    ]);
}

// Ensure templates exist for SCR-DOC-001 / SCR-DOC-002.
$template = DocumentTemplate::query()
    ->where('document_type', 'test_certificate')
    ->whereNull('institution_id')
    ->first();

if (! $template instanceof DocumentTemplate) {
    $template = DocumentTemplate::query()->create([
        'institution_id' => null,
        'document_type' => 'test_certificate',
        'name' => 'Default Merit Certificate',
        'locale_mode' => DocumentLocaleMode::Bilingual,
        'paper_size' => PdfPaperPreset::A4,
        'orientation' => DocumentOrientation::Portrait,
        'view_key' => 'document::pdf.layout',
        'options' => [
            'header' => [
                'show_logo' => true,
                'show_address' => true,
                'show_phone' => true,
                'use_brand_color' => false,
                'subtitle_en' => 'Lahore Campus',
                'subtitle_ur' => 'لاہور کیمپس',
            ],
            'footer' => [
                'show_printed_by' => true,
                'show_printed_at' => true,
                'show_qr' => true,
                'note_en' => 'Official record',
                'note_ur' => 'سرکاری ریکارڈ',
            ],
            'signatures' => [
                ['label_en' => 'Principal', 'label_ur' => 'پرنسپل', 'stored_file_uuid' => null],
            ],
            'fields_shown' => [],
        ],
        'is_default' => true,
        'version' => 1,
        'created_by' => $owner->id,
        'updated_by' => $owner->id,
    ]);
}

$instTemplate = DocumentTemplate::query()
    ->where('document_type', 'test_certificate')
    ->where('institution_id', $institution->id)
    ->first();

if (! $instTemplate instanceof DocumentTemplate) {
    DocumentTemplate::query()->create([
        'institution_id' => $institution->id,
        'document_type' => 'test_certificate',
        'name' => 'Campus Urdu Certificate',
        'locale_mode' => DocumentLocaleMode::Ur,
        'paper_size' => PdfPaperPreset::A4,
        'orientation' => DocumentOrientation::Portrait,
        'view_key' => 'document::pdf.layout',
        'options' => $template->options,
        'is_default' => true,
        'version' => 2,
        'created_by' => $owner->id,
        'updated_by' => $owner->id,
    ]);
}

// Ensure IssuedDocument rows exist (issued, superseded, revoked) for SCR-DOC-004 / 005.
$ensureFile = static function (string $name) use ($org, $owner): StoredFile {
    $ulid = (string) Str::ulid();
    $bytes = "%PDF-1.4\n%%EOF\n";
    $path = "org/{$org->uuid}/document/2026/12/{$ulid}.pdf";
    Storage::disk('private')->put($path, $bytes);

    return StoredFile::query()->create([
        'uuid' => $ulid,
        'disk' => 'private',
        'path' => $path,
        'original_name' => $name,
        'mime_type' => 'application/pdf',
        'size_bytes' => strlen($bytes),
        'checksum_sha256' => hash('sha256', $bytes),
        'scan_status' => FileScanStatus::Skipped,
        'purpose' => FilePurpose::GeneratedPdf,
        'created_by' => $owner->id,
        'updated_by' => $owner->id,
    ]);
};

$issuedDoc = IssuedDocument::query()->where('serial_no', 'TC-MS04-2026-0002')->first();
if (! $issuedDoc instanceof IssuedDocument) {
    $f2 = $ensureFile('merit-0002.pdf');
    $issuedDoc = IssuedDocument::query()->create([
        'document_type' => 'test_certificate',
        'document_template_id' => $template->id,
        'template_version' => 1,
        'serial_no' => 'TC-MS04-2026-0002',
        'verification_code' => 'AB23CD45EF67',
        'subject_type' => 'user',
        'subject_id' => $owner->id,
        'content_snapshot' => [
            'title_en' => 'Certificate of Merit',
            'title_ur' => 'سندِ امتیاز',
            'holder_name' => 'Ayesha Khan',
            'holder_name_ur' => 'عائشہ خان',
            'fields' => ['class_name' => '9-A', 'achievement_en' => 'First Position'],
            'extra' => [],
        ],
        'stored_file_id' => $f2->id,
        'issued_by' => $owner->id,
        'issued_at' => now('UTC')->subHours(2),
        'reprint_count' => 0,
        'status' => IssuedDocumentStatus::Issued,
        'created_by' => $owner->id,
        'updated_by' => $owner->id,
    ]);
    FileAttachment::query()->create([
        'stored_file_id' => $f2->id,
        'attachable_type' => 'issued_document',
        'attachable_id' => $issuedDoc->id,
        'collection' => 'generated_pdf',
        'sort_order' => 0,
        'created_by' => $owner->id,
        'updated_by' => $owner->id,
    ]);
}

if (! IssuedDocument::query()->where('serial_no', 'TC-MS04-2026-0001')->exists()) {
    $f1 = $ensureFile('merit-0001.pdf');
    IssuedDocument::query()->create([
        'document_type' => 'test_certificate',
        'document_template_id' => $template->id,
        'template_version' => 1,
        'serial_no' => 'TC-MS04-2026-0001',
        'verification_code' => 'GH67JK89MN23',
        'subject_type' => 'user',
        'subject_id' => $owner->id,
        'content_snapshot' => [
            'title_en' => 'Certificate of Merit',
            'title_ur' => 'سندِ امتیاز',
            'holder_name' => 'Ayesha Khan',
            'holder_name_ur' => 'عائشہ خان',
            'fields' => ['class_name' => '9-A'],
            'extra' => [],
        ],
        'stored_file_id' => $f1->id,
        'issued_by' => $owner->id,
        'issued_at' => now('UTC')->subDays(2),
        'reprint_count' => 1,
        'status' => IssuedDocumentStatus::Superseded,
        'superseded_by_id' => $issuedDoc->id,
        'created_by' => $owner->id,
        'updated_by' => $owner->id,
    ]);
}

if (! IssuedDocument::query()->where('serial_no', 'TC-MS04-2026-0003')->exists()) {
    $f3 = $ensureFile('merit-0003.pdf');
    IssuedDocument::query()->create([
        'document_type' => 'test_certificate',
        'document_template_id' => $template->id,
        'template_version' => 1,
        'serial_no' => 'TC-MS04-2026-0003',
        'verification_code' => 'PQ34RS56TU78',
        'subject_type' => 'user',
        'subject_id' => $owner->id,
        'content_snapshot' => [
            'title_en' => 'Certificate of Merit',
            'title_ur' => 'سندِ امتیاز',
            'holder_name' => 'Bilal Ahmed',
            'holder_name_ur' => 'بلال احمد',
            'fields' => ['class_name' => '10-B'],
            'extra' => [],
        ],
        'stored_file_id' => $f3->id,
        'issued_by' => $owner->id,
        'issued_at' => now('UTC')->subDay(),
        'reprint_count' => 0,
        'status' => IssuedDocumentStatus::Revoked,
        'revoked_at' => now('UTC')->subHours(6),
        'revoked_reason' => 'Issued against incorrect academic record entry.',
        'created_by' => $owner->id,
        'updated_by' => $owner->id,
    ]);
}

// Ensure a completed_with_errors ImportJob exists for SCR-IMX-003 carry-over screenshot re-capture.
$importJob = ImportJob::query()
    ->where('status', ImportJobStatus::CompletedWithErrors)
    ->orderByDesc('id')
    ->first();

if (! $importJob instanceof ImportJob) {
    $csvBytes = "Full name,Email\nAmina Tariq,amina@ms04demo.test\n";
    $csvUlid = (string) Str::ulid();
    $csvPath = "org/{$org->uuid}/import-export/2026/12/{$csvUlid}.csv";
    Storage::disk('private')->put($csvPath, $csvBytes);
    $csvFile = StoredFile::query()->create([
        'uuid' => $csvUlid,
        'disk' => 'private',
        'path' => $csvPath,
        'original_name' => 'demo-users.csv',
        'mime_type' => 'text/csv',
        'size_bytes' => strlen($csvBytes),
        'checksum_sha256' => hash('sha256', $csvBytes),
        'scan_status' => FileScanStatus::Skipped,
        'purpose' => FilePurpose::Import,
        'created_by' => $owner->id,
        'updated_by' => $owner->id,
    ]);

    $importJob = ImportJob::query()->create([
        'import_type' => 'users',
        'user_id' => $owner->id,
        'stored_file_id' => $csvFile->id,
        'status' => ImportJobStatus::CompletedWithErrors,
        'total_rows' => 3,
        'valid_rows' => 2,
        'warning_rows' => 0,
        'error_rows' => 1,
        'imported_rows' => 2,
        'options' => ['locale' => 'en'],
        'created_by' => $owner->id,
        'updated_by' => $owner->id,
    ]);

    ImportJobRow::query()->create([
        'import_job_id' => $importJob->id,
        'row_number' => 2,
        'status' => ImportJobRowStatus::Imported,
        'data' => ['mapped' => ['name' => 'Amina Tariq', 'email' => 'amina@ms04demo.test']],
        'messages' => ['errors' => [], 'warnings' => []],
        'created_record_type' => 'user',
        'created_record_id' => $owner->id,
    ]);
    ImportJobRow::query()->create([
        'import_job_id' => $importJob->id,
        'row_number' => 3,
        'status' => ImportJobRowStatus::Error,
        'data' => ['mapped' => ['name' => 'Bad Role User', 'role_slug' => 'invalid_role']],
        'messages' => ['errors' => [['column' => 'role_slug', 'message' => 'Role not found: invalid_role']], 'warnings' => []],
        'created_record_type' => null,
        'created_record_id' => null,
    ]);
}

echo json_encode([
    'host' => 'ms04demo.darsora.test',
    'owner_email' => $owner->email,
    'template_uuid' => $template->uuid,
    'issued_uuid' => $issuedDoc->uuid,
    'import_job_uuid' => $importJob->uuid,
], JSON_THROW_ON_ERROR).PHP_EOL;
