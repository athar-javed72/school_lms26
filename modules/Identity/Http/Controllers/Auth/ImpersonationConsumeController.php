<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Core\Contracts\ImpersonationHandoff;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;

final class ImpersonationConsumeController
{
    public function __invoke(Request $request, string $token, ImpersonationHandoff $tokens): RedirectResponse
    {
        abort_unless($request->hasValidSignature(), 403);

        $payload = $tokens->pull($token);
        abort_unless(is_array($payload), 403);

        $organizationId = Tenancy::current()->organizationId;
        abort_unless($organizationId !== null && (int) $organizationId === $payload['organization_id'], 404);

        $user = User::query()->whereKey($payload['target_user_id'])->firstOrFail();

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('impersonator_id', $payload['impersonator_id']);
        $request->session()->put('support_grant_id', $payload['grant_id']);
        $request->session()->put('auth.two_factor_confirmed', true);

        return redirect()->route('app.organization.onboarding.show');
    }
}
