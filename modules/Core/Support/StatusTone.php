<?php

declare(strict_types=1);

namespace Modules\Core\Support;

use BackedEnum;
use Illuminate\Support\Str;

final class StatusTone
{
    /**
     * D09 9.5 mapping of status keys and attendance codes to role tone and Lucide icon.
     *
     * @var array<string, array{role: string, icon: string}>
     */
    private const MAP = [
        // Generic workflow statuses
        'draft' => ['role' => 'neutral', 'icon' => 'file-pen'],
        'planning' => ['role' => 'info', 'icon' => 'calendar-check'],
        'closing' => ['role' => 'warning', 'icon' => 'alert-triangle'],
        'pending' => ['role' => 'info', 'icon' => 'clock'],
        'submitted' => ['role' => 'info', 'icon' => 'clock'],
        'issued' => ['role' => 'info', 'icon' => 'clock'],
        'scheduled' => ['role' => 'info', 'icon' => 'clock'],

        'under_review' => ['role' => 'warning', 'icon' => 'alert-triangle'],
        'returned' => ['role' => 'warning', 'icon' => 'alert-triangle'],
        'partially_paid' => ['role' => 'warning', 'icon' => 'alert-triangle'],
        'compartment' => ['role' => 'warning', 'icon' => 'alert-triangle'],
        'on_hold' => ['role' => 'warning', 'icon' => 'alert-triangle'],

        'approved' => ['role' => 'success', 'icon' => 'check-circle'],
        'published' => ['role' => 'success', 'icon' => 'check-circle'],
        'paid' => ['role' => 'success', 'icon' => 'check-circle'],
        'active' => ['role' => 'success', 'icon' => 'check-circle'],
        'pass' => ['role' => 'success', 'icon' => 'check-circle'],
        'completed' => ['role' => 'success', 'icon' => 'check-circle'],
        'resulted' => ['role' => 'success', 'icon' => 'check-circle'],

        'rejected' => ['role' => 'danger', 'icon' => 'x-circle'],
        'revoked' => ['role' => 'danger', 'icon' => 'x-circle'],
        'overdue' => ['role' => 'danger', 'icon' => 'x-circle'],
        'fail' => ['role' => 'danger', 'icon' => 'x-circle'],
        'failed' => ['role' => 'danger', 'icon' => 'x-circle'],
        'bounced' => ['role' => 'danger', 'icon' => 'x-circle'],

        'cancelled' => ['role' => 'neutral', 'icon' => 'circle-slash'],
        'superseded' => ['role' => 'neutral', 'icon' => 'circle-slash'],
        'archived' => ['role' => 'neutral', 'icon' => 'circle-slash'],
        'withdrawn' => ['role' => 'neutral', 'icon' => 'circle-slash'],
        'expired' => ['role' => 'neutral', 'icon' => 'circle-slash'],
        'inactive' => ['role' => 'neutral', 'icon' => 'circle-slash'],

        'locked' => ['role' => 'secondary', 'icon' => 'lock'],
        'withheld' => ['role' => 'secondary', 'icon' => 'lock'],
        'closed' => ['role' => 'secondary', 'icon' => 'lock'],

        // Import/Export statuses
        'uploaded' => ['role' => 'info', 'icon' => 'upload'],
        'mapping' => ['role' => 'info', 'icon' => 'table'],
        'validating' => ['role' => 'info', 'icon' => 'clock'],
        'validated' => ['role' => 'info', 'icon' => 'list-checks'],
        'importing' => ['role' => 'info', 'icon' => 'clock'],
        'completed_with_errors' => ['role' => 'warning', 'icon' => 'alert-triangle'],
        'undone' => ['role' => 'neutral', 'icon' => 'undo'],
        'queued' => ['role' => 'info', 'icon' => 'clock'],
        'processing' => ['role' => 'info', 'icon' => 'clock'],
        'valid' => ['role' => 'success', 'icon' => 'check-circle'],
        'warning' => ['role' => 'warning', 'icon' => 'alert-triangle'],
        'error' => ['role' => 'danger', 'icon' => 'x-circle'],
        'imported' => ['role' => 'success', 'icon' => 'check-circle'],
        'skipped' => ['role' => 'neutral', 'icon' => 'circle-slash'],

        // Attendance codes (D09 9.5)
        'p' => ['role' => 'success', 'icon' => 'check-circle'],
        'present' => ['role' => 'success', 'icon' => 'check-circle'],
        'a' => ['role' => 'danger', 'icon' => 'x-circle'],
        'absent' => ['role' => 'danger', 'icon' => 'x-circle'],
        'l' => ['role' => 'warning', 'icon' => 'clock'],
        'late' => ['role' => 'warning', 'icon' => 'clock'],
        'hd' => ['role' => 'warning', 'icon' => 'alert-triangle'],
        'half_day' => ['role' => 'warning', 'icon' => 'alert-triangle'],
        'lv' => ['role' => 'info', 'icon' => 'calendar-minus'],
        'leave' => ['role' => 'info', 'icon' => 'calendar-minus'],
        'h' => ['role' => 'neutral', 'icon' => 'info'],
        'holiday' => ['role' => 'neutral', 'icon' => 'info'],
        'w' => ['role' => 'neutral', 'icon' => 'info'],
        'weekend' => ['role' => 'neutral', 'icon' => 'info'],
        'nm' => ['role' => 'neutral', 'icon' => 'circle-slash'],
        'not_marked' => ['role' => 'neutral', 'icon' => 'circle-slash'],
        'su' => ['role' => 'secondary', 'icon' => 'lock'],
        'suspended' => ['role' => 'secondary', 'icon' => 'lock'],
    ];

    /**
     * @return array{key: string, role: string, icon: string, label: string}
     */
    public static function resolve(BackedEnum|string $status, ?string $customLabel = null): array
    {
        $rawKey = $status instanceof BackedEnum ? (string) $status->value : $status;
        $normalizedKey = Str::snake(trim($rawKey));
        $mapping = self::MAP[$normalizedKey] ?? ['role' => 'neutral', 'icon' => 'info'];

        $label = $customLabel;
        if ($label === null || $label === '') {
            if ($status instanceof BackedEnum && method_exists($status, 'label')) {
                $enumLabel = $status->label();
                $label = is_string($enumLabel) ? $enumLabel : self::fallbackLabel($normalizedKey);
            } else {
                $translationKey = "ui.statuses.{$normalizedKey}";
                $translated = __($translationKey);
                $label = $translated !== $translationKey ? $translated : self::fallbackLabel($normalizedKey);
            }
        }

        return [
            'key' => $normalizedKey,
            'role' => $mapping['role'],
            'icon' => $mapping['icon'],
            'label' => $label,
        ];
    }

    /**
     * @return list<string>
     */
    public static function mappedKeys(): array
    {
        return array_keys(self::MAP);
    }

    private static function fallbackLabel(string $normalizedKey): string
    {
        return ucfirst(str_replace('_', ' ', $normalizedKey));
    }
}
