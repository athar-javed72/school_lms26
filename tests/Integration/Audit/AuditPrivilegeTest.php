<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses()->group('audit_privilege');

it('allows INSERT and SELECT only on audit_logs and login_events for the restricted application user', function (): void {
    $restrictedUser = (string) config('database.connections.mysql_audit_test.username');
    expect($restrictedUser)->not->toBe('')
        ->and($restrictedUser)->not->toBe('root');

    $conn = DB::connection('mysql_audit_test');
    $rootConn = DB::connection('mysql');
    $markerAction = 'audit.privilege.test_'.Str::lower(Str::random(8));
    $markerIdentifier = 'p***_'.Str::lower(Str::random(6)).'@darsora.test';
    $cacheKey = 'audit_priv_test_'.Str::lower(Str::random(8));
    $now = now()->format('Y-m-d H:i:s.v');

    try {
        // 1. INSERT and SELECT succeed on audit_logs.
        $conn->table('audit_logs')->insert([
            'action' => $markerAction,
            'module' => 'audit',
            'reason' => 'Privilege separation test',
            'created_at' => $now,
        ]);

        $auditRow = $conn->table('audit_logs')->where('action', $markerAction)->first();
        expect($auditRow)->not->toBeNull();

        // 2. INSERT and SELECT succeed on login_events.
        $conn->table('login_events')->insert([
            'identifier_masked' => $markerIdentifier,
            'event' => 'login_succeeded',
            'created_at' => $now,
        ]);

        $loginRow = $conn->table('login_events')->where('identifier_masked', $markerIdentifier)->first();
        expect($loginRow)->not->toBeNull();

        // 3. UPDATE and DELETE fail on audit_logs.
        expect(static fn (): int => $conn->table('audit_logs')
            ->where('action', $markerAction)
            ->update(['reason' => 'Tampered']))
            ->toThrow(QueryException::class);

        expect(static fn (): int => $conn->table('audit_logs')
            ->where('action', $markerAction)
            ->delete())
            ->toThrow(QueryException::class);

        // 4. UPDATE and DELETE fail on login_events.
        expect(static fn (): int => $conn->table('login_events')
            ->where('identifier_masked', $markerIdentifier)
            ->update(['portal' => 'tampered']))
            ->toThrow(QueryException::class);

        expect(static fn (): int => $conn->table('login_events')
            ->where('identifier_masked', $markerIdentifier)
            ->delete())
            ->toThrow(QueryException::class);

        // 5. Normal DML (UPDATE and DELETE) succeeds on non-audit tables.
        $conn->table('cache')->insert([
            'key' => $cacheKey,
            'value' => 'initial',
            'expiration' => time() + 60,
        ]);

        $updated = $conn->table('cache')->where('key', $cacheKey)->update(['value' => 'updated']);
        $deleted = $conn->table('cache')->where('key', $cacheKey)->delete();

        expect($updated)->toBe(1)
            ->and($deleted)->toBe(1);
    } finally {
        $rootConn->table('audit_logs')->where('action', $markerAction)->delete();
        $rootConn->table('login_events')->where('identifier_masked', $markerIdentifier)->delete();
        $rootConn->table('cache')->where('key', $cacheKey)->delete();
    }
});
