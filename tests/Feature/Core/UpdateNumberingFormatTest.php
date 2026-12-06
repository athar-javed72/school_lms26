<?php

declare(strict_types=1);

use Modules\Core\Actions\UpdateNumberingFormat;
use Modules\Core\Data\NumberingFormat;
use Modules\Core\Enums\NumberingResetPolicy;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\NumberingSequence;
use Modules\Core\Support\Registries\NumberingFormatRegistry;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    app(NumberingFormatRegistry::class)->register('test_invoice', new NumberingFormat(
        format: 'INV-{SEQ:4}',
        padding: 4,
        isGapless: false,
        resetPolicy: NumberingResetPolicy::Never,
    ));
});

it('creates and updates organization numbering formats with audit', function (): void {
    $fixture = TwoTenantFixture::create();
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    inTenant($fixture->orgA, static function () use ($owner): void {
        $created = app(UpdateNumberingFormat::class)->execute(
            sequenceKey: 'test_invoice',
            format: 'INV-{YYYY}-{SEQ:5}',
            nextValue: 10,
            userId: (int) $owner->id,
        );

        expect($created->format)->toBe('INV-{YYYY}-{SEQ:5}')
            ->and($created->next_value)->toBe(10);

        assertAudited('core.numbering.updated', $created);

        $updated = app(UpdateNumberingFormat::class)->execute(
            sequenceKey: 'test_invoice',
            format: 'BILL-{SEQ:4}',
            nextValue: 12,
            userId: (int) $owner->id,
        );

        expect($updated->format)->toBe('BILL-{SEQ:4}')
            ->and($updated->next_value)->toBe(12);
    });
});

it('refuses to reduce the numbering counter', function (): void {
    $fixture = TwoTenantFixture::create();
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    inTenant($fixture->orgA, static function () use ($owner): void {
        app(UpdateNumberingFormat::class)->execute(
            sequenceKey: 'test_invoice',
            format: 'INV-{SEQ:4}',
            nextValue: 20,
            userId: (int) $owner->id,
        );

        expect(static fn () => app(UpdateNumberingFormat::class)->execute(
            sequenceKey: 'test_invoice',
            format: 'INV-{SEQ:4}',
            nextValue: 5,
            userId: (int) $owner->id,
        ))->toThrow(DomainRuleViolation::class, __('core::errors.numbering_counter_reduced'));

        expect(NumberingSequence::query()->where('sequence_key', 'test_invoice')->value('next_value'))->toBe(20);
    });
});
