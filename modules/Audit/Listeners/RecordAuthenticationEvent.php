<?php

declare(strict_types=1);

namespace Modules\Audit\Listeners;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Modules\Core\Contracts\Audit\LoginEventRecorder;
use Modules\Core\Data\LoginEventEntry;
use Modules\Core\Enums\LoginEventType;
use Modules\Core\Tenancy\TenantContext;
use Modules\Identity\Models\User;

final class RecordAuthenticationEvent
{
    public function __construct(
        private readonly LoginEventRecorder $recorder,
    ) {}

    public function handle(Login|Logout|Failed|PasswordReset|Lockout $event): void
    {
        $context = app()->bound(TenantContext::class) ? app(TenantContext::class) : null;
        $request = match (true) {
            $event instanceof Lockout => $event->request,
            app()->bound('request') => request(),
            default => null,
        };

        [$type, $user, $credentials] = match (true) {
            $event instanceof Login => [LoginEventType::LoginSucceeded, $event->user, []],
            $event instanceof Logout => [LoginEventType::Logout, $event->user, []],
            $event instanceof Failed => [LoginEventType::LoginFailed, $event->user, $event->credentials],
            $event instanceof PasswordReset => [LoginEventType::PasswordReset, $event->user, []],
            $event instanceof Lockout => [LoginEventType::Lockout, null, []],
        };

        $userId = $this->resolveUserId($user);
        $organizationId = $this->resolveOrganizationId($user, $context);
        $portal = $this->resolvePortal($user, $context);
        $identifier = $this->resolveIdentifier($user, $credentials, $request);

        $this->recorder->record(new LoginEventEntry(
            event: $type,
            organizationId: $organizationId,
            userId: $userId,
            identifier: $identifier,
            portal: $portal,
            ipAddress: $request?->ip(),
            userAgent: $request?->userAgent(),
        ));
    }

    private function resolveUserId(mixed $user): ?int
    {
        if (! $user instanceof Authenticatable) {
            return null;
        }

        $id = $user->getAuthIdentifier();

        return is_numeric($id) ? (int) $id : null;
    }

    private function resolveOrganizationId(mixed $user, ?TenantContext $context): ?int
    {
        if ($user instanceof User) {
            return $user->organization_id ?? $context?->organizationId;
        }

        return $context?->organizationId;
    }

    private function resolvePortal(mixed $user, ?TenantContext $context): ?string
    {
        if ($context?->portal !== null) {
            return $context->portal;
        }

        if ($user instanceof User) {
            return $user->preferred_portal;
        }

        return null;
    }

    /**
     * @param  array<mixed>  $credentials
     */
    private function resolveIdentifier(mixed $user, array $credentials, ?Request $request): ?string
    {
        foreach (['identifier', 'email', 'mobile_e164', 'mobile', 'username'] as $key) {
            if (isset($credentials[$key]) && is_string($credentials[$key]) && $credentials[$key] !== '') {
                return $credentials[$key];
            }
        }

        if ($request !== null) {
            foreach (['identifier', 'email', 'mobile_e164', 'mobile', 'username'] as $key) {
                $input = $request->input($key);
                if (is_string($input) && $input !== '') {
                    return $input;
                }
            }
        }

        if ($user instanceof User) {
            return $user->email ?? $user->mobile_e164 ?? $user->username;
        }

        return null;
    }
}
