<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Rules\BranchExists;
use Modules\Core\Tenancy\Tenancy;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Models\NotificationDispatch;
use Modules\Organization\Models\Branch;

/**
 * SCR-NTF-009 estimate and publish. Publishing additionally requires a level-2 reason and
 * notification.broadcast.publish (checked by the controller through the policy).
 */
final class BroadcastRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('createBroadcast', NotificationDispatch::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $supported = array_map(static fn (NotificationChannel $channel): string => $channel->value, NotificationChannel::supported());

        return [
            'roles' => ['required', 'array', 'min:1', 'max:30'],
            'roles.*' => ['string', 'max:60', 'distinct'],
            'branch_id' => ['nullable', 'integer', new BranchExists(Branch::class, 'id')],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['string', 'in:'.implode(',', $supported), 'distinct'],
            'title' => ['required', 'string', 'max:150'],
            'title_ur' => ['nullable', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:1000'],
            'message_ur' => ['nullable', 'string', 'max:1000'],
            'reason' => [$this->isPublishing() ? 'required' : 'nullable', 'string', 'min:10', 'max:500'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $user = $this->user();
            if ($user === null || $this->branchId() !== null) {
                return;
            }

            $visibility = app(PermissionChecker::class)->visibility($user, 'notification.broadcast.create', Tenancy::current()->activeBranchId);
            if ($visibility !== VisibilityLevel::Organization) {
                $validator->errors()->add('branch_id', (string) __('notification::errors.broadcast_branch_required'));
            }
        });
    }

    public function isPublishing(): bool
    {
        return $this->routeIs('app.notification.broadcasts.store');
    }

    /**
     * @return list<string>
     */
    public function roles(): array
    {
        $roles = $this->input('roles');

        return is_array($roles) ? array_values(array_filter($roles, 'is_string')) : [];
    }

    public function branchId(): ?int
    {
        $branch = $this->input('branch_id');

        return is_numeric($branch) && (int) $branch > 0 ? (int) $branch : null;
    }

    /**
     * @return list<NotificationChannel>
     */
    public function channels(): array
    {
        $channels = [];
        foreach ((array) $this->input('channels', []) as $value) {
            $channel = is_string($value) ? NotificationChannel::tryFrom($value) : null;
            if ($channel !== null && $channel->isSupported()) {
                $channels[] = $channel;
            }
        }

        return $channels;
    }

    /**
     * @return array{title: string, title_ur: string|null, message: string, message_ur: string|null}
     */
    public function content(): array
    {
        $titleUr = $this->input('title_ur');
        $messageUr = $this->input('message_ur');

        return [
            'title' => trim((string) $this->input('title')),
            'title_ur' => is_string($titleUr) && trim($titleUr) !== '' ? trim($titleUr) : null,
            'message' => trim((string) $this->input('message')),
            'message_ur' => is_string($messageUr) && trim($messageUr) !== '' ? trim($messageUr) : null,
        ];
    }

    public function reason(): string
    {
        return trim((string) $this->input('reason'));
    }
}
