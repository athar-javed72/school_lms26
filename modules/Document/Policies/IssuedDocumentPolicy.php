<?php

declare(strict_types=1);

namespace Modules\Document\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Support\Authorization\BasePolicy;
use Modules\Document\Models\IssuedDocument;

final class IssuedDocumentPolicy extends BasePolicy
{
    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'document.issued.view');
    }

    public function view(Authenticatable $actor, IssuedDocument $record): bool
    {
        if (! $this->allows($actor, 'document.issued.view', $record)) {
            return false;
        }

        return $this->canViewSubject($actor, $record);
    }

    public function download(Authenticatable $actor, IssuedDocument $record): bool
    {
        return $this->view($actor, $record);
    }

    public function issue(Authenticatable $actor, ?IssuedDocument $record = null): bool
    {
        return $this->allows($actor, 'document.issued.issue', $record);
    }

    public function manage(Authenticatable $actor, IssuedDocument $record): bool
    {
        return $this->allows($actor, 'document.issued.manage', $record);
    }

    private function canViewSubject(Authenticatable $actor, IssuedDocument $record): bool
    {
        $morphedClass = Relation::getMorphedModel($record->subject_type);
        if ($morphedClass === null) {
            return true;
        }

        $subject = $record->subject;
        if ($subject === null) {
            return false;
        }

        if (Gate::getPolicyFor($subject) === null) {
            return true;
        }

        return Gate::forUser($actor)->allows('view', $subject);
    }
}
