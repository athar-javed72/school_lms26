<?php

declare(strict_types=1);

namespace Modules\Identity\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class UserInvited implements ShouldDispatchAfterCommit
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $organizationId,
        public readonly int $userId,
        public readonly string $userUuid,
        public readonly string $name,
        public readonly ?string $email = null,
        public readonly ?string $loginUrl = null,
    ) {}

    /**
     * @return array<string, string|null>
     */
    public function notificationPayload(): array
    {
        return [
            'name' => $this->name,
            'login_url' => $this->loginUrl ?? url('/login'),
        ];
    }

    /**
     * @return array{type: string, id: int}
     */
    public function notificationSource(): array
    {
        return ['type' => 'user', 'id' => $this->userId];
    }
}
