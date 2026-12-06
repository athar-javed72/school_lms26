<?php

declare(strict_types=1);

use Modules\Core\Support\IconRenderer;

it('keeps width and height on child shapes when rendering icons', function (): void {
    IconRenderer::clearCache();

    $html = IconRenderer::render('lock', 'size-5')->toHtml();

    expect($html)
        ->toContain('viewBox="0 0 24 24"')
        ->toContain('width="18"')
        ->toContain('height="11"')
        ->not->toMatch('/<svg[^>]*\swidth="/');
});
