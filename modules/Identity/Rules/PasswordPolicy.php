<?php

declare(strict_types=1);

namespace Modules\Identity\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\Password;
use Modules\Identity\Contracts\BreachedPasswordChecker;
use Modules\Identity\Models\User;
use Modules\Identity\Services\PermissionResolver;

final class PasswordPolicy implements ValidationRule
{
    public function __construct(
        private readonly ?User $user = null,
        private readonly bool $isPlatform = false,
        private readonly bool $isGuardianOrStudent = false,
    ) {}

    public static function forUser(User $user): self
    {
        return new self(
            user: $user,
            isPlatform: $user->isPlatformUser(),
            isGuardianOrStudent: false,
        );
    }

    public static function forGuardianOrStudent(): self
    {
        return new self(isGuardianOrStudent: true);
    }

    public static function forPlatform(): self
    {
        return new self(isPlatform: true);
    }

    public static function forStaff(): self
    {
        return new self;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail(__('validation.string', ['attribute' => $attribute]));

            return;
        }

        $min = $this->minimumLength();
        $rule = Password::min($min);

        $validator = validator(
            [$attribute => $value],
            [$attribute => [$rule]],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->get($attribute) as $message) {
                $fail($message);
            }

            return;
        }

        if (! $this->requiresUncompromisedCheck() || ! (bool) config('identity.breached_password_check', true)) {
            return;
        }

        $compromised = app(BreachedPasswordChecker::class)->isCompromised($value);
        if ($compromised === true) {
            $fail(__('validation.password.uncompromised'));
        }
    }

    public function minimumLength(): int
    {
        if ($this->isGuardianOrStudent) {
            return 8;
        }

        if ($this->isPlatform || $this->userHoldsSensitivePermission()) {
            return 12;
        }

        return 10;
    }

    private function requiresUncompromisedCheck(): bool
    {
        return $this->isPlatform || ! $this->isGuardianOrStudent;
    }

    private function userHoldsSensitivePermission(): bool
    {
        if ($this->user === null) {
            return false;
        }

        /** @var PermissionResolver $resolver */
        $resolver = app(PermissionResolver::class);

        return $resolver->hasSensitivePermission($this->user);
    }
}
