<?php

declare(strict_types=1);

namespace Modules\Document\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Document\Models\IssuedDocument;

final class RevokeDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $document = $this->route('issued_document');

        return $document instanceof IssuedDocument
            && ($this->user()?->can('manage', $document) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:10', 'max:255'],
        ];
    }
}
