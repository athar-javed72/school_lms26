<?php

declare(strict_types=1);

namespace Modules\Identity\Services\Fortify;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\Core\Contracts\Audit\LoginEventRecorder;
use Modules\Core\Data\LoginEventEntry;
use Modules\Core\Enums\LoginEventType;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Contracts\OtpDelivery;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Identity\Services\LoginIdentifierNormalizer;
use Modules\Organization\Enums\OrganizationStatus;
use Modules\Organization\Models\Organization;

final class AuthenticateUser
{
    public function __construct(
        private readonly LoginIdentifierNormalizer $normalizer,
        private readonly LoginEventRecorder $loginEventRecorder,
        private readonly OtpDelivery $otpDelivery,
    ) {}

    public function __invoke(Request $request): ?User
    {
        $identifier = (string) $request->input('identifier', $request->input('email', ''));
        $password = (string) $request->input('password', '');
        $normalized = $this->normalizer->normalize($identifier);

        $isPlatformHost = $this->isPlatformHost($request);
        $user = $this->findUser($normalized, $isPlatformHost);

        if ($user === null || ! Hash::check($password, $user->password)) {
            if ($user !== null) {
                $this->recordFailure($user, $identifier, $isPlatformHost);
            }

            return null;
        }

        if ($user->status === UserStatus::Inactive || $user->deactivated_at !== null) {
            throw ValidationException::withMessages([
                'identifier' => [__('identity::auth.failed')],
            ]);
        }

        if ($user->locked_until !== null && $user->locked_until->isFuture()) {
            $minutes = max(1, (int) ceil(now()->diffInSeconds($user->locked_until) / 60));

            throw ValidationException::withMessages([
                'identifier' => [__('identity::auth.locked', ['minutes' => $minutes])],
            ]);
        }

        if ($user->status === UserStatus::Locked) {
            throw ValidationException::withMessages([
                'identifier' => [__('identity::auth.failed')],
            ]);
        }

        if ($isPlatformHost && ! $user->isPlatformUser()) {
            throw ValidationException::withMessages([
                'identifier' => [__('identity::auth.failed')],
            ]);
        }

        if (! $isPlatformHost && $user->isPlatformUser()) {
            throw ValidationException::withMessages([
                'identifier' => [__('identity::auth.failed')],
            ]);
        }

        if (! $isPlatformHost) {
            $organizationId = Tenancy::current()->organizationId;
            if ($organizationId === null || (int) $user->organization_id !== (int) $organizationId) {
                throw ValidationException::withMessages([
                    'identifier' => [__('identity::auth.failed')],
                ]);
            }

            $organization = Organization::query()->find($organizationId);
            if ($organization instanceof Organization && $organization->status === OrganizationStatus::Archived) {
                throw ValidationException::withMessages([
                    'identifier' => [__('identity::auth.failed')],
                ]);
            }
        }

        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => Hash::make($password)])->save();
        }

        $user->forceFill([
            'failed_login_count' => 0,
            'locked_until' => null,
            'status' => UserStatus::Active,
            'last_login_at' => CarbonImmutable::now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        return $user;
    }

    /**
     * @param  array{type: 'mobile'|'email'|'username', value: string}  $normalized
     */
    private function findUser(array $normalized, bool $isPlatformHost): ?User
    {
        if ($normalized['value'] === '') {
            return null;
        }

        $column = match ($normalized['type']) {
            'mobile' => 'mobile_e164',
            'email' => 'email',
            'username' => 'username',
        };

        $query = User::query()->withoutGlobalScopes();

        if ($isPlatformHost) {
            $query->whereNull('organization_id');
        } else {
            $organizationId = Tenancy::current()->organizationId;
            if ($organizationId === null) {
                return null;
            }

            $query->where('organization_key', (int) $organizationId);
        }

        return $query->where($column, $normalized['value'])->first();
    }

    private function recordFailure(User $user, string $identifier, bool $isPlatformHost): void
    {
        $recentFailures = (int) $user->failed_login_count + 1;
        $updates = [
            'failed_login_count' => $recentFailures,
        ];

        if ($recentFailures >= 10) {
            $updates['locked_until'] = CarbonImmutable::now()->addMinutes(15);
            $updates['status'] = UserStatus::Locked;
            $user->forceFill($updates)->save();

            $this->loginEventRecorder->record(new LoginEventEntry(
                event: LoginEventType::Lockout,
                organizationId: $user->organization_id,
                userId: (int) $user->id,
                identifier: $identifier,
                portal: $isPlatformHost ? 'platform' : 'app',
            ));

            if (is_string($user->email) && $user->email !== '') {
                $this->otpDelivery->send(
                    destination: $user->email,
                    code: 'LOCKOUT',
                    purpose: OtpPurpose::PasswordReset,
                    channel: OtpChannel::Email,
                    user: $user,
                );
            }

            throw ValidationException::withMessages([
                'identifier' => [__('identity::auth.locked', ['minutes' => 15])],
            ]);
        }

        $user->forceFill($updates)->save();
    }

    private function isPlatformHost(Request $request): bool
    {
        $platformHost = strtolower((string) config('darsora.hosts.platform'));

        return strtolower($request->getHost()) === $platformHost;
    }
}
