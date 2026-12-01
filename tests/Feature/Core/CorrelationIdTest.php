<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Monolog\Handler\TestHandler;

beforeEach(function (): void {
    Route::get('/_test/correlation/ok', function () {
        Log::channel('app')->info('correlation probe');

        return response()->json([
            'correlation_id' => request()->attributes->get('correlation_id'),
        ]);
    });

    Route::get('/_test/correlation/error', function (): void {
        throw new RuntimeException('Simulated failure');
    });
});

it('generates a ULID correlation id when absent and echoes it in responses and error JSON', function (): void {
    $response = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.25'])
        ->getJson('/_test/correlation/ok');

    $response->assertOk();
    $headerId = (string) $response->headers->get('X-Correlation-Id');
    expect(Str::isUlid($headerId))->toBeTrue()
        ->and($response->json('correlation_id'))->toBe($headerId);

    $errorResponse = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.25'])
        ->getJson('/_test/correlation/error');

    $errorResponse->assertStatus(500);
    $errorHeaderId = (string) $errorResponse->headers->get('X-Correlation-Id');
    expect(Str::isUlid($errorHeaderId))->toBeTrue()
        ->and($errorResponse->json('correlation_id'))->toBe($errorHeaderId);
});

it('accepts a valid incoming X-Correlation-Id from internal callers only and adds it to log context', function (): void {
    $testHandler = new TestHandler;
    $monolog = Log::channel('app')->getLogger();
    if (method_exists($monolog, 'pushHandler')) {
        $monolog->pushHandler($testHandler);
    }

    $internalId = '01JINTERNALTRACE0000000001';

    $internalResponse = $this->withServerVariables(['REMOTE_ADDR' => '10.10.1.5'])
        ->withHeaders(['X-Correlation-Id' => $internalId])
        ->getJson('/_test/correlation/ok');

    $internalResponse->assertOk()
        ->assertHeader('X-Correlation-Id', $internalId)
        ->assertJsonPath('correlation_id', $internalId);

    $records = $testHandler->getRecords();
    expect($records)->not->toBeEmpty();
    $lastRecord = end($records);
    expect($lastRecord->extra['correlation_id'] ?? $lastRecord->context['correlation_id'] ?? null)
        ->toBe($internalId);

    $externalSpoof = '01JEXTERNALSPOOF0000000002';
    $externalResponse = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])
        ->withHeaders(['X-Correlation-Id' => $externalSpoof])
        ->getJson('/_test/correlation/error');

    $externalResponse->assertStatus(500);
    $assigned = (string) $externalResponse->headers->get('X-Correlation-Id');
    expect($assigned)->not->toBe($externalSpoof)
        ->and(Str::isUlid($assigned))->toBeTrue()
        ->and($externalResponse->json('correlation_id'))->toBe($assigned);
});

it('rejects malformed incoming X-Correlation-Id headers even from internal callers', function (): void {
    $response = $this->withServerVariables(['REMOTE_ADDR' => '172.16.0.10'])
        ->withHeaders(['X-Correlation-Id' => '<script>alert(1)</script>'])
        ->getJson('/_test/correlation/ok');

    $response->assertOk();
    $headerId = (string) $response->headers->get('X-Correlation-Id');
    expect(Str::isUlid($headerId))->toBeTrue()
        ->and($headerId)->not->toContain('<script>');
});
