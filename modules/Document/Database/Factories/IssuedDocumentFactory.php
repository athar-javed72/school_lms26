<?php

declare(strict_types=1);

namespace Modules\Document\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Core\Models\StoredFile;
use Modules\Document\Enums\IssuedDocumentStatus;
use Modules\Document\Models\DocumentTemplate;
use Modules\Document\Models\IssuedDocument;
use Modules\Identity\Models\User;

/**
 * @extends Factory<IssuedDocument>
 */
final class IssuedDocumentFactory extends Factory
{
    protected $model = IssuedDocument::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
        $code = '';
        $max = strlen($alphabet) - 1;
        for ($i = 0; $i < 12; $i++) {
            $code .= $alphabet[random_int(0, $max)];
        }

        return [
            'document_type' => 'test_certificate',
            'document_template_id' => static fn (): int => DocumentTemplate::factory()->create()->id,
            'template_version' => 1,
            'serial_no' => 'TC-'.strtoupper(Str::random(10)),
            'verification_code' => $code,
            'subject_type' => 'user',
            'subject_id' => 1,
            'content_snapshot' => [
                'title_en' => 'Test Certificate',
                'title_ur' => 'ٹیسٹ سرٹیفکیٹ',
                'holder_name' => 'Ayesha Khan',
                'holder_name_ur' => 'عائشہ خان',
                'fields' => ['achievement' => 'Honor Roll'],
                'extra' => [],
            ],
            'stored_file_id' => static fn (): int => StoredFile::factory()->create()->id,
            'issued_by' => static fn (): int => User::factory()->create()->id,
            'issued_at' => now('UTC'),
            'reprint_count' => 0,
            'status' => IssuedDocumentStatus::Issued,
            'superseded_by_id' => null,
            'revoked_at' => null,
            'revoked_reason' => null,
        ];
    }
}
