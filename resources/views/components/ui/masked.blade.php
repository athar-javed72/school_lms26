@props([
    'value' => null,
    'permission' => 'core.pii.view_full',
    'type' => 'generic',
])

@php
    use Modules\Core\Contracts\Authorization\PermissionChecker;
    use Modules\Core\Services\PiiMasker;

    $user = auth()->user();
    $checker = app(PermissionChecker::class);
    $masker = app(PiiMasker::class);
    $canView = $user !== null && $checker->can($user, (string) $permission);
    $raw = is_string($value) ? $value : (is_scalar($value) ? (string) $value : '');

    $display = match ((string) $type) {
        'cnic' => $canView ? $raw : ($masker->maskCnic($raw) ?? ''),
        'phone' => $canView ? $raw : ($masker->maskPhone($raw) ?? ''),
        default => $canView ? $raw : ($masker->maskGeneric($raw, 0, 0) ?? ''),
    };
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-1']) }}>
    <bdi dir="ltr" class="font-tabular">{{ $display }}</bdi>
    @unless ($canView)
        <span
            class="inline-flex text-ink-muted"
            title="{{ __('ui.masked_requires_permission') }}"
            aria-label="{{ __('ui.masked_requires_permission') }}"
        >
            <x-ui.icon name="lock" size="size-3.5" />
        </span>
    @endunless
</span>
