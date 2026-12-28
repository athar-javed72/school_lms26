<?php

declare(strict_types=1);

namespace Modules\Document\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Core\Models\StoredFile;
use Modules\Core\Rules\TenantExists;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Enums\DocumentOrientation;
use Modules\Document\Enums\PdfPaperPreset;
use Modules\Document\Models\DocumentTemplate;
use Modules\Organization\Models\Institution;

final class UpdateDocumentTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $template = $this->route('template');

        return $template instanceof DocumentTemplate
            && ($this->user()?->can('update', $template) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxKb = max(1, intdiv((int) config('document.signature_max_bytes', 2 * 1024 * 1024), 1024));

        return [
            'institution_uuid' => ['nullable', 'string', 'size:26', new TenantExists(Institution::class, 'uuid')],
            'name' => ['required', 'string', 'max:150'],
            'locale_mode' => ['required', 'string', Rule::enum(DocumentLocaleMode::class)],
            'paper_size' => ['required', 'string', Rule::enum(PdfPaperPreset::class)],
            'orientation' => ['required', 'string', Rule::enum(DocumentOrientation::class)],
            'is_default' => ['nullable', 'boolean'],
            'header' => ['nullable', 'array'],
            'header.show_logo' => ['nullable', 'boolean'],
            'header.show_address' => ['nullable', 'boolean'],
            'header.show_phone' => ['nullable', 'boolean'],
            'header.use_brand_color' => ['nullable', 'boolean'],
            'header.subtitle_en' => ['nullable', 'string', 'max:200'],
            'header.subtitle_ur' => ['nullable', 'string', 'max:200'],
            'footer' => ['nullable', 'array'],
            'footer.show_printed_by' => ['nullable', 'boolean'],
            'footer.show_printed_at' => ['nullable', 'boolean'],
            'footer.show_qr' => ['nullable', 'boolean'],
            'footer.note_en' => ['nullable', 'string', 'max:255'],
            'footer.note_ur' => ['nullable', 'string', 'max:255'],
            'fields_shown' => ['nullable', 'array'],
            'fields_shown.*' => ['nullable', 'boolean'],
            'signatures' => ['nullable', 'array', 'max:4'],
            'signatures.*.label_en' => ['nullable', 'string', 'max:80'],
            'signatures.*.label_ur' => ['nullable', 'string', 'max:80'],
            'signatures.*.stored_file_uuid' => ['nullable', 'string', 'size:26', new TenantExists(StoredFile::class, 'uuid')],
            'signature_files' => ['nullable', 'array', 'max:4'],
            'signature_files.*' => ['nullable', 'file', 'mimes:png', 'mimetypes:image/png', "max:{$maxKb}"],
        ];
    }
}
