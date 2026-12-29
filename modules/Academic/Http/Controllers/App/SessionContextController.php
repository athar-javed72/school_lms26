<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Academic\Contracts\CurrentSessionResolver;
use Modules\Academic\Models\AcademicSession;
use Modules\Core\Rules\TenantExists;
use Modules\Organization\Models\Institution;

final class SessionContextController extends Controller
{
    public function __invoke(Request $request, CurrentSessionResolver $resolver): RedirectResponse
    {
        $this->authorize('viewAny', AcademicSession::class);

        $data = $request->validate([
            'institution_uuid' => ['required', 'string', new TenantExists(Institution::class)],
            'session_uuid' => ['nullable', 'string', new TenantExists(AcademicSession::class)],
        ]);

        /** @var Institution $institution */
        $institution = Institution::query()->where('uuid', $data['institution_uuid'])->firstOrFail();

        if (! empty($data['session_uuid'])) {
            /** @var AcademicSession $session */
            $session = AcademicSession::query()->where('uuid', $data['session_uuid'])->firstOrFail();
            $this->authorize('view', $session);
            $resolver->selectForInstitution($institution, $session);
        } else {
            $resolver->clearForInstitution($institution);
        }

        return back();
    }
}
