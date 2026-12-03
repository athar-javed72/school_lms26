<?php

declare(strict_types=1);

namespace Modules\Identity\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Contracts\OtpDelivery;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\OneTimePassword;
use Modules\Identity\Models\User;
use Modules\Organization\Enums\OrganizationStatus;
use Modules\Organization\Models\Organization;

final class OtpService
{
    public const CODE_LENGTH = 6;

    public const TTL_MINUTES = 5;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_SECONDS = 60;

    public const MAX_SENDS_PER_HOUR = 5;

    public function __construct(
        private readonly OtpDelivery $delivery,
    ) {}

    /**
     * @return array{issued: bool, retry_after: int|null}
     */
    public function issue(
        string $destination,
        OtpPurpose $purpose,
        ?User $user = null,
        ?OtpChannel $channel = null,
    ): array {
        $normalizedDestination = $this->normalizeDestination($destination);
        $resolvedChannel = $channel ?? $this->detectChannel($normalizedDestination);
        $now = CarbonImmutable::now();

        if ($user !== null && ! $this->mayReceiveOtp($user)) {
            return [
                'issued' => false,
                'retry_after' => null,
            ];
        }

        $recent = OneTimePassword::query()
            ->where('destination', $normalizedDestination)
            ->where('purpose', $purpose->value)
            ->whereNull('consumed_at')
            ->where('created_at', '>=', $now->subSeconds(self::RESEND_SECONDS))
            ->orderByDesc('created_at')
            ->first();

        if ($recent !== null) {
            $retryAfter = self::RESEND_SECONDS - $now->diffInSeconds($recent->created_at);

            return [
                'issued' => false,
                'retry_after' => max(1, (int) $retryAfter),
            ];
        }

        $hourlyCount = OneTimePassword::query()
            ->where('destination', $normalizedDestination)
            ->where('created_at', '>=', $now->subHour())
            ->count();

        if ($hourlyCount >= self::MAX_SENDS_PER_HOUR) {
            throw new DomainRuleViolation(
                errorCode: 'identity.otp_send_limit',
                translationKey: 'identity::errors.otp_send_limit',
            );
        }

        $code = $this->generateCode();
        $organizationId = $user?->organization_id;
        if ($organizationId === null && Tenancy::current()->hasOrganization()) {
            $organizationId = Tenancy::current()->organizationId;
        }

        OneTimePassword::query()->create([
            'organization_id' => $organizationId,
            'user_id' => $user?->id,
            'channel' => $resolvedChannel,
            'destination' => $normalizedDestination,
            'purpose' => $purpose,
            'code_hash' => $this->hashCode($normalizedDestination, $purpose, $code),
            'attempts' => 0,
            'expires_at' => $now->addMinutes(self::TTL_MINUTES),
            'consumed_at' => null,
            'ip_address' => request()->ip(),
            'created_at' => $now,
        ]);

        $this->delivery->send(
            destination: $normalizedDestination,
            code: $code,
            purpose: $purpose,
            channel: $resolvedChannel,
            user: $user,
        );

        return [
            'issued' => true,
            'retry_after' => self::RESEND_SECONDS,
        ];
    }

    public function verify(string $destination, OtpPurpose $purpose, string $code): bool
    {
        $normalizedDestination = $this->normalizeDestination($destination);
        $normalizedCode = preg_replace('/\s+/', '', trim($code)) ?? '';

        return DB::transaction(function () use ($normalizedDestination, $purpose, $normalizedCode): bool {
            /** @var OneTimePassword|null $otp */
            $otp = OneTimePassword::query()
                ->where('destination', $normalizedDestination)
                ->where('purpose', $purpose->value)
                ->whereNull('consumed_at')
                ->orderByDesc('created_at')
                ->lockForUpdate()
                ->first();

            if ($otp === null) {
                return false;
            }

            if ($otp->expires_at->isPast()) {
                return false;
            }

            if ($otp->attempts >= self::MAX_ATTEMPTS) {
                return false;
            }

            $otp->attempts++;
            $otp->save();

            if (! hash_equals($otp->code_hash, $this->hashCode($normalizedDestination, $purpose, $normalizedCode))) {
                return false;
            }

            $otp->consumed_at = CarbonImmutable::now();
            $otp->save();

            return true;
        });
    }

    public function pruneExpired(): int
    {
        return OneTimePassword::query()
            ->where(static function ($query): void {
                $query->where('expires_at', '<', CarbonImmutable::now()->subDay())
                    ->orWhereNotNull('consumed_at');
            })
            ->where('created_at', '<', CarbonImmutable::now()->subDay())
            ->delete();
    }

    public function hashCode(string $destination, OtpPurpose $purpose, string $code): string
    {
        $normalizedDestination = $this->normalizeDestination($destination);
        $normalizedCode = preg_replace('/\s+/', '', trim($code)) ?? '';
        $payload = $normalizedDestination.'|'.$purpose->value.'|'.$normalizedCode;

        return hash_hmac('sha256', $payload, $this->otpPepper());
    }

    private function mayReceiveOtp(User $user): bool
    {
        if ($user->status !== UserStatus::Active || $user->deactivated_at !== null) {
            return false;
        }

        if ($user->organization_id === null) {
            return true;
        }

        $organization = Organization::query()->find($user->organization_id);
        if ($organization === null) {
            return false;
        }

        return $organization->status !== OrganizationStatus::Suspended
            && $organization->status !== OrganizationStatus::Archived;
    }

    private function otpPepper(): string
    {
        $appKey = (string) config('app.key');

        return hash_hmac('sha256', 'identity.otp', $appKey);
    }

    private function generateCode(): string
    {
        return str_pad((string) random_int(0, 999999), self::CODE_LENGTH, '0', STR_PAD_LEFT);
    }

    private function normalizeDestination(string $destination): string
    {
        $trimmed = trim($destination);

        if (str_contains($trimmed, '@')) {
            return mb_strtolower($trimmed);
        }

        return $trimmed;
    }

    private function detectChannel(string $destination): OtpChannel
    {
        return str_contains($destination, '@') ? OtpChannel::Email : OtpChannel::Sms;
    }
}
