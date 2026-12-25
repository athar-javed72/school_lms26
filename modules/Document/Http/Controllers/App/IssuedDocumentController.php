<?php

declare(strict_types=1);

namespace Modules\Document\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Modules\Core\Services\FileStorageService;
use Modules\Document\Actions\ReissueDocument;
use Modules\Document\Actions\RenderDocument;
use Modules\Document\Actions\RevokeDocument;
use Modules\Document\Http\Requests\App\ReissueDocumentRequest;
use Modules\Document\Http\Requests\App\RevokeDocumentRequest;
use Modules\Document\Models\IssuedDocument;
use Modules\Document\Queries\IssuedDocumentQuery;
use Modules\Document\Services\DocumentTypeRegistry;
use Modules\Identity\Models\User;

final class IssuedDocumentController extends Controller
{
    public function index(
        Request $request,
        IssuedDocumentQuery $query,
        DocumentTypeRegistry $typeRegistry,
    ): View {
        $this->authorize('viewAny', IssuedDocument::class);

        $filters = [
            'document_type' => $request->query('document_type'),
            'status' => $request->query('status'),
            'serial' => $request->query('serial'),
        ];

        return view('document::app.issued.index', [
            'documents' => $query->paginate($filters),
            'types' => $typeRegistry->all(),
            'filters' => [
                'document_type' => is_string($filters['document_type']) ? $filters['document_type'] : '',
                'status' => is_string($filters['status']) ? $filters['status'] : '',
                'serial' => is_string($filters['serial']) ? $filters['serial'] : '',
            ],
        ]);
    }

    public function show(
        IssuedDocument $issuedDocument,
        DocumentTypeRegistry $typeRegistry,
    ): View {
        $this->authorize('view', $issuedDocument);

        $issuedDocument->load(['template', 'issuer', 'supersededBy', 'storedFile']);

        return view('document::app.issued.show', [
            'document' => $issuedDocument,
            'documentType' => $typeRegistry->has($issuedDocument->document_type)
                ? $typeRegistry->get($issuedDocument->document_type)
                : null,
        ]);
    }

    public function manage(
        Request $request,
        IssuedDocument $issuedDocument,
        DocumentTypeRegistry $typeRegistry,
    ): View {
        $user = $request->user();
        if ($user !== null && $user->can('manage', $issuedDocument)) {
            $this->authorize('manage', $issuedDocument);
        } else {
            $this->authorize('issue', $issuedDocument);
        }

        $issuedDocument->load(['template', 'issuer', 'supersededBy']);

        return view('document::app.issued.manage', [
            'document' => $issuedDocument,
            'documentType' => $typeRegistry->has($issuedDocument->document_type)
                ? $typeRegistry->get($issuedDocument->document_type)
                : null,
        ]);
    }

    public function download(
        Request $request,
        IssuedDocument $issuedDocument,
        FileStorageService $fileStorage,
    ): RedirectResponse {
        $this->authorize('download', $issuedDocument);

        $storedFile = $issuedDocument->storedFile;
        if ($storedFile === null) {
            abort(404);
        }

        $ttl = (int) config('document.signed_url_ttl_minutes', 5);

        return redirect()->away($fileStorage->temporaryUrl($storedFile, $request->user(), $ttl));
    }

    public function reprint(
        Request $request,
        IssuedDocument $issuedDocument,
        RenderDocument $renderer,
    ): Response {
        $this->authorize('view', $issuedDocument);

        /** @var User $actor */
        $actor = $request->user();
        $pdfBytes = $renderer->reprint($issuedDocument, $actor);
        $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '-', $issuedDocument->serial_no.'.pdf') ?? 'document.pdf';

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$safeName}\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function reissue(
        ReissueDocumentRequest $request,
        IssuedDocument $issuedDocument,
        ReissueDocument $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $replacement = $action->execute($issuedDocument, $actor, (string) $request->validated('reason'));

        return redirect()
            ->route('app.document.issued.show', $replacement)
            ->with('status', __('document::screens.issued.reissued', ['serial' => $replacement->serial_no]));
    }

    public function revoke(
        RevokeDocumentRequest $request,
        IssuedDocument $issuedDocument,
        RevokeDocument $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $action->execute($issuedDocument, $actor, (string) $request->validated('reason'));

        return redirect()
            ->route('app.document.issued.show', $issuedDocument)
            ->with('status', __('document::screens.issued.revoked'));
    }
}
