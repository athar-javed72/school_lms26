<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Modules\Identity\Models\User;
use Modules\Platform\Actions\EndImpersonation;

final class ImpersonationController
{
    public function end(Request $request, EndImpersonation $action): RedirectResponse
    {
        Gate::authorize('platform.impersonation.end');

        $impersonatorId = $request->session()->get('impersonator_id');
        $grantId = $request->session()->get('support_grant_id');
        $user = $request->user();

        abort_unless(is_numeric($impersonatorId) && is_numeric($grantId) && $user instanceof User, 403);

        $action->execute((int) $grantId, (int) $impersonatorId, (int) $user->id);

        $request->session()->forget(['impersonator_id', 'support_grant_id']);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $host = config('darsora.hosts.platform');
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME);
        $scheme = is_string($scheme) && $scheme !== '' ? $scheme : 'http';

        return redirect()->away($scheme.'://'.$host.'/platform/platform/support-access');
    }
}
