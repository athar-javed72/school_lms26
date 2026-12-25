<?php

declare(strict_types=1);

namespace Modules\Document\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Core\Support\Authorization\BasePolicy;
use Modules\Document\Models\DocumentTemplate;

final class DocumentTemplatePolicy extends BasePolicy
{
    public function viewAny(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'document.template.view');
    }

    public function view(Authenticatable $actor, DocumentTemplate $record): bool
    {
        return $this->allows($actor, 'document.template.view', $record);
    }

    public function create(Authenticatable $actor): bool
    {
        return $this->allows($actor, 'document.template.create');
    }

    public function update(Authenticatable $actor, ?DocumentTemplate $record = null): bool
    {
        return $this->allows($actor, 'document.template.update', $record);
    }

    public function delete(Authenticatable $actor, DocumentTemplate $record): bool
    {
        return $this->allows($actor, 'document.template.delete', $record);
    }
}
