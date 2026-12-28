<?php

declare(strict_types=1);

namespace Modules\Document\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Core\Models\StoredFile;
use Modules\Core\Services\FileStorageService;
use Modules\Document\Actions\DeleteDocumentTemplate;
use Modules\Document\Actions\RenderDocument;
use Modules\Document\Actions\SaveDocumentTemplate;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Http\Requests\App\StoreDocumentTemplateRequest;
use Modules\Document\Http\Requests\App\UpdateDocumentTemplateRequest;
use Modules\Document\Models\DocumentTemplate;
use Modules\Document\Services\DocumentTemplateResolver;
use Modules\Document\Services\DocumentTypeRegistry;
use Modules\Identity\Models\User;
use Modules\Organization\Models\Institution;

final class DocumentTemplateController extends Controller
{
    public function index(DocumentTypeRegistry $typeRegistry): View
    {
        $this->authorize('viewAny', DocumentTemplate::class);

        $types = $typeRegistry->all();
        $templates = DocumentTemplate::query()
            ->with('institution')
            ->orderBy('document_type')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->paginate(25);

        $institutions = Institution::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('document::app.templates.index', [
            'types' => $types,
            'templates' => $templates,
            'institutions' => $institutions,
        ]);
    }

    public function store(
        StoreDocumentTemplateRequest $request,
        SaveDocumentTemplate $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $institutionId = null;
        if (isset($validated['institution_uuid']) && is_string($validated['institution_uuid']) && $validated['institution_uuid'] !== '') {
            $institutionId = Institution::query()->where('uuid', $validated['institution_uuid'])->value('id');
        }

        $template = $action->execute(
            documentTypeKey: (string) $validated['document_type'],
            attributes: [
                'institution_id' => $institutionId,
                'name' => $validated['name'],
                'locale_mode' => $validated['locale_mode'] ?? null,
                'paper_size' => $validated['paper_size'] ?? null,
                'orientation' => $validated['orientation'] ?? null,
                'is_default' => (bool) ($validated['is_default'] ?? true),
                'options' => [],
            ],
            actor: $actor,
        );

        return redirect()
            ->route('app.document.templates.edit', $template)
            ->with('status', __('document::screens.templates.created'));
    }

    public function edit(
        DocumentTemplate $template,
        DocumentTypeRegistry $typeRegistry,
        DocumentTemplateResolver $templateResolver,
    ): View {
        $this->authorize('update', $template);

        $type = $typeRegistry->has($template->document_type)
            ? $typeRegistry->get($template->document_type)
            : null;
        $options = $templateResolver->normalizeOptions($template->options, $type);

        $institutions = Institution::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('document::app.templates.edit', [
            'template' => $template,
            'documentType' => $type,
            'options' => $options,
            'institutions' => $institutions,
        ]);
    }

    public function update(
        UpdateDocumentTemplateRequest $request,
        DocumentTemplate $template,
        SaveDocumentTemplate $action,
        DocumentTypeRegistry $typeRegistry,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $institutionId = null;
        if (isset($validated['institution_uuid']) && is_string($validated['institution_uuid']) && $validated['institution_uuid'] !== '') {
            $institutionId = Institution::query()->where('uuid', $validated['institution_uuid'])->value('id');
        }

        // Only allow keeping signature file UUIDs already attached to this template.
        $existingSignatureUuids = [];
        $currentSignatures = is_array($template->options['signatures'] ?? null) ? $template->options['signatures'] : [];
        foreach ($currentSignatures as $sig) {
            if (is_array($sig) && is_string($sig['stored_file_uuid'] ?? null) && $sig['stored_file_uuid'] !== '') {
                $existingSignatureUuids[$sig['stored_file_uuid']] = true;
            }
        }

        $sanitizedSignatures = [];
        $rawSignatures = is_array($validated['signatures'] ?? null) ? $validated['signatures'] : [];
        $rawFiles = $request->file('signature_files', []);
        /** @var array<int, UploadedFile|null> $indexedFiles */
        $indexedFiles = [];

        foreach ($rawSignatures as $index => $sig) {
            if (! is_array($sig)) {
                continue;
            }
            $labelEn = trim((string) ($sig['label_en'] ?? ''));
            if ($labelEn === '') {
                continue;
            }
            $candidateUuid = is_string($sig['stored_file_uuid'] ?? null) ? trim($sig['stored_file_uuid']) : '';
            $safeUuid = ($candidateUuid !== '' && isset($existingSignatureUuids[$candidateUuid])) ? $candidateUuid : null;

            $newIndex = count($sanitizedSignatures);
            $sanitizedSignatures[] = [
                'label_en' => $labelEn,
                'label_ur' => is_string($sig['label_ur'] ?? null) ? trim($sig['label_ur']) : null,
                'stored_file_uuid' => $safeUuid,
            ];

            if (is_array($rawFiles) && isset($rawFiles[$index])) {
                $indexedFiles[$newIndex] = $rawFiles[$index];
            }
        }

        $fieldsShown = [];
        if ($typeRegistry->has($template->document_type)) {
            $type = $typeRegistry->get($template->document_type);
            $postedFields = is_array($validated['fields_shown'] ?? null) ? $validated['fields_shown'] : [];
            foreach (array_keys($type->availableFields()) as $fieldKey) {
                $fieldsShown[$fieldKey] = (bool) ($postedFields[$fieldKey] ?? false);
            }
        }

        $header = is_array($validated['header'] ?? null) ? $validated['header'] : [];
        $footer = is_array($validated['footer'] ?? null) ? $validated['footer'] : [];

        $action->execute(
            documentTypeKey: $template->document_type,
            attributes: [
                'institution_id' => $institutionId,
                'name' => $validated['name'],
                'locale_mode' => $validated['locale_mode'],
                'paper_size' => $validated['paper_size'],
                'orientation' => $validated['orientation'],
                'is_default' => (bool) ($validated['is_default'] ?? false),
                'options' => [
                    'header' => [
                        'show_logo' => (bool) ($header['show_logo'] ?? false),
                        'show_address' => (bool) ($header['show_address'] ?? false),
                        'show_phone' => (bool) ($header['show_phone'] ?? false),
                        'use_brand_color' => (bool) ($header['use_brand_color'] ?? false),
                        'subtitle_en' => $header['subtitle_en'] ?? null,
                        'subtitle_ur' => $header['subtitle_ur'] ?? null,
                    ],
                    'footer' => [
                        'show_printed_by' => (bool) ($footer['show_printed_by'] ?? false),
                        'show_printed_at' => (bool) ($footer['show_printed_at'] ?? false),
                        'show_qr' => (bool) ($footer['show_qr'] ?? false),
                        'note_en' => $footer['note_en'] ?? null,
                        'note_ur' => $footer['note_ur'] ?? null,
                    ],
                    'signatures' => $sanitizedSignatures,
                    'fields_shown' => $fieldsShown,
                ],
            ],
            actor: $actor,
            existing: $template,
            signatureFiles: $indexedFiles,
        );

        return redirect()
            ->route('app.document.templates.edit', $template)
            ->with('status', __('document::screens.templates.updated'));
    }

    public function destroy(
        Request $request,
        DocumentTemplate $template,
        DeleteDocumentTemplate $action,
    ): RedirectResponse {
        $this->authorize('delete', $template);

        /** @var User $actor */
        $actor = $request->user();
        $action->execute($template, $actor);

        return redirect()
            ->route('app.document.templates.index')
            ->with('status', __('document::screens.templates.deleted'));
    }

    public function preview(
        Request $request,
        DocumentTemplate $template,
        RenderDocument $renderer,
    ): Response {
        $this->authorize('view', $template);

        $localeParam = $request->query('locale_mode');
        $localeMode = is_string($localeParam) ? DocumentLocaleMode::tryFrom($localeParam) : null;

        $pdfBytes = $renderer->previewSample($template->document_type, $template, $localeMode);
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';
        $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '-', $template->document_type.'-preview.pdf') ?? 'preview.pdf';

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$safeName}\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function previewType(
        Request $request,
        string $type,
        DocumentTypeRegistry $typeRegistry,
        RenderDocument $renderer,
    ): Response {
        Gate::authorize('viewAny', DocumentTemplate::class);

        if (! $typeRegistry->has($type)) {
            abort(404);
        }

        $localeParam = $request->query('locale_mode');
        $localeMode = is_string($localeParam) ? DocumentLocaleMode::tryFrom($localeParam) : null;

        $pdfBytes = $renderer->previewSample($type, null, $localeMode);
        $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '-', $type.'-sample.pdf') ?? 'sample.pdf';

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$safeName}\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function signature(
        Request $request,
        DocumentTemplate $template,
        string $fileUuid,
        FileStorageService $fileStorage,
    ): RedirectResponse {
        $this->authorize('view', $template);

        $allowedUuids = [];
        $signatures = is_array($template->options['signatures'] ?? null) ? $template->options['signatures'] : [];
        foreach ($signatures as $sig) {
            if (is_array($sig) && is_string($sig['stored_file_uuid'] ?? null) && $sig['stored_file_uuid'] !== '') {
                $allowedUuids[$sig['stored_file_uuid']] = true;
            }
        }

        if (! isset($allowedUuids[$fileUuid])) {
            abort(404);
        }

        $storedFile = StoredFile::query()
            ->where('uuid', $fileUuid)
            ->where('mime_type', 'image/png')
            ->firstOrFail();

        $ttl = (int) config('document.signed_url_ttl_minutes', 5);

        return redirect()->away($fileStorage->temporaryUrl($storedFile, $request->user(), $ttl));
    }
}
