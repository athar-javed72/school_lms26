@props([
    'name',
    'size' => null,
    'label' => null,
])

@php
    $sizeClass = $size ?? 'size-5';
    $userClass = trim((string) ($attributes->get('class') ?? ''));
    $hasSizeClass = preg_match('/(?:^|\s)(?:size|w|h)-/', $userClass) === 1;
    $classes = $hasSizeClass ? $userClass : trim($sizeClass.' '.$userClass);
@endphp

{{ \Modules\Core\Support\IconRenderer::render((string) $name, $classes, $label ? (string) $label : null) }}
