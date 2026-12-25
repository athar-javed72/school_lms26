<?php

declare(strict_types=1);

namespace Modules\Document\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Enums\DocumentOrientation;
use Modules\Document\Enums\PdfPaperPreset;
use Modules\Document\Models\DocumentTemplate;

/**
 * @extends Factory<DocumentTemplate>
 */
final class DocumentTemplateFactory extends Factory
{
    protected $model = DocumentTemplate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'institution_id' => null,
            'document_type' => 'test_certificate',
            'name' => 'Certificate Template '.$this->faker->words(2, true),
            'locale_mode' => DocumentLocaleMode::Bilingual,
            'paper_size' => PdfPaperPreset::A4,
            'orientation' => DocumentOrientation::Portrait,
            'view_key' => 'document::pdf.layout',
            'options' => [
                'header' => [
                    'show_logo' => true,
                    'show_address' => true,
                    'show_phone' => true,
                    'subtitle_en' => null,
                    'subtitle_ur' => null,
                ],
                'footer' => [
                    'show_printed_by' => true,
                    'show_printed_at' => true,
                    'show_qr' => true,
                    'note_en' => null,
                    'note_ur' => null,
                ],
                'signatures' => [],
                'fields_shown' => [],
            ],
            'is_default' => false,
            'version' => 1,
        ];
    }

    public function defaultTemplate(): self
    {
        return $this->state(static fn (): array => [
            'is_default' => true,
        ]);
    }
}
