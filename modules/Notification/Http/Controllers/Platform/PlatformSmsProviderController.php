<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Controllers\Platform;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;
use Modules\Notification\Actions\UpdatePlatformSmsProvider;
use Modules\Notification\Http\Requests\UpdatePlatformSmsProviderRequest;

/**
 * SCR-PLT-016 form target for the platform SMS fallback provider (DEC-243). The form itself lives
 * on the platform health screen.
 */
final class PlatformSmsProviderController extends Controller
{
    public function update(UpdatePlatformSmsProviderRequest $request, UpdatePlatformSmsProvider $action): RedirectResponse
    {
        Gate::authorize('platform.organization.manage');

        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->execute(
                actor: $actor,
                driver: (string) $request->validated('driver'),
                senderId: $request->sender(),
                isActive: $request->boolean('is_active'),
                rateLimitPerMinute: $request->rateLimit(),
                credentials: $request->credentials(),
            );
        } catch (DomainRuleViolation $e) {
            return back()
                ->withInput($request->except('credentials'))
                ->withErrors(['credentials' => $e->translatedMessage()])
                ->with('toast', $e->translatedMessage());
        }

        return redirect()
            ->to(route('platform.platform.health.show').'#platform-sms')
            ->with('toast', __('notification::screens.platform_sms.saved'));
    }
}
