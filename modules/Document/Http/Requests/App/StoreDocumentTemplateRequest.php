<?php

declare(strict_types=1);

namespace Modules\Document\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Core\Rules\TenantExists;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Enums\DocumentOrientation;
use Modules\Document\Enums\PdfPaperPreset;
use Modules\Document\Models\DocumentTemplate;
use Modules\Document\Services\DocumentTypeRegistry;
use Modules\Organization\Models\Institution;

final class StoreDocumentTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', DocumentTemplate::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $registry = app(DocumentTypeRegistry::class);
        $allowedTypes = array_keys($registry->all());

        return [
            'document_type' => ['required', 'string', Rule::in($allowedTypes)],
            'institution_uuid' => ['nullable', 'string', 'size:26', new TenantExists(Institution::class, 'uuid')],
            'name' => ['required', 'string', 'max:150'],
            'locale_mode' => ['nullable', 'string', Rule::enum(DocumentLocaleMode::class)],
            'paper_size' => ['nullable', 'string', Rule::enum(PdfPaperPreset::class)],
            'orientation' => ['nullable', 'string', Rule::enum(DocumentOrientation::class)],
            'is_default' => ['nullable', 'boolean'],
        ];
    }
}
