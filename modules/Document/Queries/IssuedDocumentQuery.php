<?php

declare(strict_types=1);

namespace Modules\Document\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\Document\Models\IssuedDocument;

final class IssuedDocumentQuery
{
    /**
     * @param  array{document_type?: string|null, status?: string|null, serial?: string|null}  $filters
     * @return LengthAwarePaginator<int, IssuedDocument>
     */
    public function paginate(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = IssuedDocument::query()
            ->with(['template', 'issuer', 'supersededBy'])
            ->orderByDesc('issued_at')
            ->orderByDesc('id');

        $type = isset($filters['document_type']) ? trim((string) $filters['document_type']) : '';
        if ($type !== '') {
            $query->where('document_type', $type);
        }

        $status = isset($filters['status']) ? trim((string) $filters['status']) : '';
        if ($status !== '') {
            $query->where('status', $status);
        }

        $serial = isset($filters['serial']) ? trim((string) $filters['serial']) : '';
        if ($serial !== '') {
            $query->where(static function (Builder $q) use ($serial): void {
                $escaped = addcslashes($serial, '%_\\');
                $q->where('serial_no', 'like', "%{$escaped}%")
                    ->orWhere('verification_code', $serial);
            });
        }

        return $query->paginate($perPage)->withQueryString();
    }
}
