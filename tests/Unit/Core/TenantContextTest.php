<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\MissingTenantContext;
use Modules\Core\Tenancy\Tenancy;
use Modules\Core\Tenancy\TenantContext;
use Monolog\Handler\TestHandler;
use Tests\TestCase;

uses(TestCase::class);

it('throws MissingTenantContext from requireOrganization when unset and tracks branch mode', function (): void {
    $context = new TenantContext;

    expect($context->hasOrganization())->toBeFalse()
        ->and($context->isAllBranchesMode())->toBeTrue()
        ->and($context->isReadOnly())->toBeFalse();

    expect(static fn (): int => $context->requireOrganization())
        ->toThrow(MissingTenantContext::class);

    $context->organizationId = 42;
    $context->activeBranchId = 7;

    expect($context->hasOrganization())->toBeTrue()
        ->and($context->requireOrganization())->toBe(42)
        ->and($context->isAllBranchesMode())->toBeFalse();

    $context->activeBranchId = null;
    expect($context->isAllBranchesMode())->toBeTrue();
});

it('restores bypass state after callback completion or exception and records audit/security log', function (): void {
    // Test security log fallback when AuditRecorder is not bound (before/without Audit binding)
    app()->offsetUnset(AuditRecorder::class);

    $testHandler = new TestHandler;
    $monolog = Log::channel('security')->getLogger();
    if (method_exists($monolog, 'pushHandler')) {
        $monolog->pushHandler($testHandler);
    }

    Tenancy::actAs(101);
    expect(Tenancy::isBypassed())->toBeFalse();

    $result = Tenancy::bypass(static function (): string {
        expect(Tenancy::isBypassed())->toBeTrue();

        return 'ok';
    }, 'Platform aggregate count');

    expect($result)->toBe('ok')
        ->and(Tenancy::isBypassed())->toBeFalse()
        ->and($testHandler->getRecords())->not->toBeEmpty();

    $lastSecurityRecord = $testHandler->getRecords()[array_key_last($testHandler->getRecords())];
    expect($lastSecurityRecord->context['reason'] ?? null)->toBe('Platform aggregate count');

    // Exception inside bypass still restores bypass flag
    try {
        Tenancy::bypass(static function (): void {
            expect(Tenancy::isBypassed())->toBeTrue();
            throw new RuntimeException('Boom inside bypass');
        }, 'Diagnostic probe');
    } catch (RuntimeException) {
        // expected
    }

    expect(Tenancy::isBypassed())->toBeFalse();

    // Nested bypass preserves outer bypass until outer exits
    Tenancy::bypass(static function (): void {
        expect(Tenancy::isBypassed())->toBeTrue();
        try {
            Tenancy::bypass(static function (): void {
                throw new RuntimeException('Inner failure');
            }, 'Inner bypass');
        } catch (RuntimeException) {
            // expected
        }
        expect(Tenancy::isBypassed())->toBeTrue();
    }, 'Outer bypass');

    expect(Tenancy::isBypassed())->toBeFalse();

    // Empty reason is rejected
    expect(static fn (): mixed => Tenancy::bypass(static fn (): string => 'x', '   '))
        ->toThrow(InvalidArgumentException::class);

    // Records through AuditRecorder contract when bound
    $recorded = [];
    $recorder = new class($recorded) implements AuditRecorder
    {
        /** @param array<int, AuditEntry> $entries */
        public function __construct(public array &$entries) {}

        public function record(AuditEntry $entry): void
        {
            $this->entries[] = $entry;
        }
    };
    app()->instance(AuditRecorder::class, $recorder);

    Tenancy::bypass(static fn (): bool => true, 'Audited platform query');

    expect($recorded)->toHaveCount(1)
        ->and($recorded[0]->action)->toBe('core.tenancy.bypassed')
        ->and($recorded[0]->module)->toBe('core')
        ->and($recorded[0]->reason)->toBe('Audited platform query');

    Tenancy::forget();
});
