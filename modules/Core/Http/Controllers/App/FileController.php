<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers\App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Enums\FileScanStatus;
use Modules\Core\Models\StoredFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class FileController
{
    public function __invoke(Request $request, StoredFile $storedFile): StreamedResponse
    {
        $user = $request->user();
        if ($user === null) {
            abort(403);
        }

        $signedUid = $request->query('uid');
        if (! is_string($signedUid) || $signedUid === '' || (string) $user->getAuthIdentifier() !== $signedUid) {
            abort(403);
        }

        $userOrgId = $user->getAttribute('organization_id');
        if ($userOrgId !== null && (int) $userOrgId !== (int) $storedFile->organization_id) {
            abort(403);
        }

        if ($storedFile->scan_status === FileScanStatus::Infected) {
            abort(403);
        }

        $attachments = $storedFile->attachments()->with('attachable')->get();
        if ($attachments->isEmpty()) {
            abort(403);
        }

        $authorized = false;
        foreach ($attachments as $attachment) {
            $attachable = $attachment->attachable;
            if ($attachable !== null && Gate::forUser($user)->allows('view', $attachable)) {
                $authorized = true;
                break;
            }
        }

        if (! $authorized) {
            abort(403);
        }

        $disk = Storage::disk($storedFile->disk);
        if (! $disk->exists($storedFile->path)) {
            abort(404);
        }

        $safeName = str_replace(['"', '\\', "\r", "\n", '/'], '_', $storedFile->original_name);
        $disposition = $storedFile->isImage() ? 'inline' : 'attachment';

        return $disk->response(
            path: $storedFile->path,
            name: $safeName,
            headers: [
                'Content-Type' => $storedFile->mime_type,
                'X-Content-Type-Options' => 'nosniff',
            ],
            disposition: $disposition,
        );
    }
}
