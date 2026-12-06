<?php

declare(strict_types=1);

use Modules\Core\Data\NumberingFormat;
use Modules\Core\Enums\NumberingResetPolicy;
use Modules\Core\Models\NumberingSequence;
use Modules\Core\Support\Registries\NumberingFormatRegistry;
use Modules\Core\Tenancy\Tenancy;
use Tests\Support\TwoTenantFixture;

beforeEach(function (): void {
    ensureIdentityPermissionsSynced();

    app(NumberingFormatRegistry::class)->register('receipt_voucher', new NumberingFormat(
        format: 'RV-{SEQ:5}',
        padding: 5,
        isGapless: false,
        resetPolicy: NumberingResetPolicy::Never,
    ));
});

it('renders the numbering screen and saves a format through http', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->get("http://{$host}/app/core/numbering")
        ->assertOk()
        ->assertSee('receipt_voucher', false);

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->put("http://{$host}/app/core/numbering", [
            'sequence_key' => 'receipt_voucher',
            'format' => 'RV-{YYYY}-{SEQ:6}',
            'next_value' => 25,
        ])
        ->assertRedirect();

    inTenant($fixture->orgA, static function (): void {
        $row = NumberingSequence::query()->where('sequence_key', 'receipt_voucher')->first();
        expect($row)->not->toBeNull()
            ->and($row?->format)->toBe('RV-{YYYY}-{SEQ:6}')
            ->and($row?->next_value)->toBe(25);
    });

    assertAudited('core.numbering.updated');
});

it('returns validation feedback when the counter would be reduced', function (): void {
    $fixture = TwoTenantFixture::create();
    $host = $fixture->tenantA['domain']->domain;
    $owner = actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']);

    inTenant($fixture->orgA, static function () use ($owner): void {
        NumberingSequence::query()->create([
            'sequence_key' => 'receipt_voucher',
            'scope_type' => 'organization',
            'scope_id' => Tenancy::current()->requireOrganization(),
            'period_key' => '',
            'format' => 'RV-{SEQ:5}',
            'padding' => 5,
            'is_gapless' => false,
            'reset_policy' => NumberingResetPolicy::Never,
            'next_value' => 40,
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);
    });

    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->from("http://{$host}/app/core/numbering")
        ->put("http://{$host}/app/core/numbering", [
            'sequence_key' => 'receipt_voucher',
            'format' => 'RV-{SEQ:5}',
            'next_value' => 5,
        ])
        ->assertRedirect()
        ->assertSessionHas('toast');
});
