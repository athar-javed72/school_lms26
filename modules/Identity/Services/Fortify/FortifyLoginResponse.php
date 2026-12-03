<?php

declare(strict_types=1);

namespace Modules\Identity\Services\Fortify;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Modules\Identity\Services\HomeRedirector;

final class FortifyLoginResponse implements LoginResponseContract
{
    public function __construct(
        private readonly HomeRedirector $homeRedirector,
    ) {}

    /**
     * @param  Request  $request
     * @return JsonResponse|RedirectResponse
     */
    public function toResponse($request)
    {
        $url = $this->homeRedirector->url();

        return $request->wantsJson()
            ? response()->json(['two_factor' => false, 'redirect' => $url])
            : redirect()->intended($url);
    }
}
