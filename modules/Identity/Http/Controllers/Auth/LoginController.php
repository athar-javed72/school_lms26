<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Http\Requests\Auth\LoginRequest;
use Modules\Identity\Models\User;
use Modules\Identity\Services\CompleteAuthenticatedSession;
use Modules\Identity\Services\DeviceTokenCookie;
use Modules\Identity\Services\Fortify\AuthenticateUser;
use Modules\Identity\Services\HomeRedirector;
use Modules\Organization\Models\Organization;
use Symfony\Component\HttpFoundation\Response;

final class LoginController extends Controller
{
    public function __construct(
        private readonly AuthenticateUser $authenticateUser,
        private readonly CompleteAuthenticatedSession $completeSession,
        private readonly DeviceTokenCookie $deviceTokenCookie,
        private readonly HomeRedirector $homeRedirector,
    ) {}

    public function show(Request $request): View
    {
        $this->applyGuestLocale($request);

        return view('identity::public.login', [
            'organizationName' => $this->organizationName(),
            'platform' => false,
        ]);
    }

    public function platformShow(Request $request): View
    {
        $this->applyGuestLocale($request);

        return view('identity::public.login', [
            'organizationName' => config('darsora.product_name'),
            'platform' => true,
        ]);
    }

    public function store(LoginRequest $request): RedirectResponse|Response
    {
        $user = ($this->authenticateUser)($request);

        if (! $user instanceof User) {
            throw ValidationException::withMessages([
                'identifier' => [__('identity::auth.failed')],
            ]);
        }

        $deviceToken = $this->completeSession->complete($request, $user, $request->boolean('remember'));
        $redirect = redirect()->intended($this->homeRedirector->url($user));

        return $redirect->withCookie($this->deviceTokenCookie->makeCookie($deviceToken));
    }

    public function platformStore(LoginRequest $request): RedirectResponse|Response
    {
        return $this->store($request);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route($request->routeIs('auth.platform.*') ? 'auth.platform.login' : 'auth.login');
    }

    private function organizationName(): ?string
    {
        if (! Tenancy::current()->hasOrganization()) {
            return null;
        }

        $orgId = Tenancy::current()->requireOrganization();

        return Organization::query()->whereKey($orgId)->value('display_name');
    }

    private function applyGuestLocale(Request $request): void
    {
        $locale = $request->query('locale');
        if (is_string($locale) && in_array($locale, ['en', 'ur'], true)) {
            $request->session()->put('locale', $locale);
        }
    }
}
