<?php

declare(strict_types=1);

namespace Modules\Identity\Services;

use Carbon\CarbonImmutable;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Models\PasswordResetToken;
use Modules\Identity\Models\User;

final class OrganizationPasswordBroker
{
    public const TTL_MINUTES = 60;

    public function createToken(User $user, OtpChannel $channel): string
    {
        $plain = bin2hex(random_bytes(32));
        $now = CarbonImmutable::now();

        PasswordResetToken::query()->create([
            'organization_id' => $user->organization_id,
            'user_id' => $user->id,
            'token_hash' => $this->hash($plain),
            'channel' => $channel,
            'created_at' => $now,
            'expires_at' => $now->addMinutes(self::TTL_MINUTES),
            'used_at' => null,
        ]);

        return $plain;
    }

    public function validate(string $token, ?int $organizationId = null): ?User
    {
        $record = $this->findActive($token, $organizationId);

        if ($record === null) {
            return null;
        }

        return User::query()
            ->withoutGlobalScopes()
            ->whereKey($record->user_id)
            ->first();
    }

    public function markUsed(string $token): void
    {
        $record = $this->findActive($token);

        if ($record === null) {
            return;
        }

        $record->used_at = CarbonImmutable::now();
        $record->save();
    }

    public function invalidateForUser(User $user): void
    {
        PasswordResetToken::query()
            ->where('user_id', $user->id)
            ->whereNull('used_at')
            ->update(['used_at' => CarbonImmutable::now()]);
    }

    private function findActive(string $token, ?int $organizationId = null): ?PasswordResetToken
    {
        $query = PasswordResetToken::query()
            ->where('token_hash', $this->hash($token))
            ->whereNull('used_at')
            ->where('expires_at', '>', CarbonImmutable::now());

        if (func_num_args() > 1) {
            $query->where('organization_id', $organizationId);
        }

        return $query->first();
    }

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
