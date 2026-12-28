<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Modules\Academic\Actions\ActivateSession;
use Modules\Academic\Actions\CloseSession;
use Modules\Academic\Actions\CreateSession;
use Modules\Academic\Actions\DeleteSession;
use Modules\Academic\Actions\StartClosingSession;
use Modules\Academic\Actions\UpdateSession;
use Modules\Academic\Contracts\AcademicClassUsage;
use Modules\Academic\Contracts\SessionCloseCheck;
use Modules\Academic\Contracts\SessionCloseCheckRegistry;
use Modules\Academic\Data\SessionCloseCheckResult;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Events\SessionActivated;
use Modules\Academic\Events\SessionClosed;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Services\SessionDefaultsResolver;
use Modules\Core\Enums\PeriodLockModule;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\PeriodLock;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Organization;

afterEach(function (): void {
    Carbon::setTestNow();
});

it('resolves session defaults for national school, college, and Cambridge tracks', function (): void {
    $org = Organization::factory()->create();

    inTenant($org, static function (): void {
        $resolver = app(SessionDefaultsResolver::class);

        $school = Institution::factory()->create(['type' => InstitutionType::School, 'curriculum' => InstitutionCurriculum::National]);
        $college = Institution::factory()->create(['type' => InstitutionType::College, 'curriculum' => InstitutionCurriculum::National]);

        $schoolDates = $resolver->resolveDates($school, AcademicTrack::National, 2026);
        expect($schoolDates['starts_on']->toDateString())->toBe('2026-04-01')
            ->and($schoolDates['ends_on']->toDateString())->toBe('2027-03-31')
            ->and($schoolDates['admission_opens_on']->toDateString())->toBe('2026-02-01')
            ->and($schoolDates['admission_closes_on']->toDateString())->toBe('2026-04-30')
            ->and($schoolDates['promotion_date']->toDateString())->toBe('2027-03-31');

        $collegeDates = $resolver->resolveDates($college, AcademicTrack::National, 2026);
        expect($collegeDates['starts_on']->toDateString())->toBe('2026-09-01')
            ->and($collegeDates['ends_on']->toDateString())->toBe('2027-08-31')
            ->and($collegeDates['promotion_date']->toDateString())->toBe('2027-08-31');

        $cambridgeDates = $resolver->resolveDates($school, AcademicTrack::Cambridge, 2026);
        expect($cambridgeDates['starts_on']->toDateString())->toBe('2026-08-01')
            ->and($cambridgeDates['ends_on']->toDateString())->toBe('2027-07-31')
            ->and($cambridgeDates['promotion_date']->toDateString())->toBe('2027-07-31');
    });
});

it('enforces DEC-79 planning and active uniqueness at action and database levels', function (): void {
    $org = Organization::factory()->create();
    $actor = actingAsRole('org_owner', organization: $org);

    inTenant($org, static function () use ($org, $actor): void {
        $institution = Institution::factory()->create(['type' => InstitutionType::School, 'curriculum' => InstitutionCurriculum::Dual]);

        $create = app(CreateSession::class);
        $s1 = $create->execute($institution, [
            'track' => AcademicTrack::National,
            'name' => '2026-2027',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
        ], $actor->id);

        // Action blocks second planning session on same track
        expect(fn () => $create->execute($institution, [
            'track' => AcademicTrack::National,
            'name' => '2027-2028',
            'starts_on' => '2027-04-01',
            'ends_on' => '2028-03-31',
        ], $actor->id))->toThrow(DomainRuleViolation::class);

        // Different track planning session is allowed
        $c1 = $create->execute($institution, [
            'track' => AcademicTrack::Cambridge,
            'name' => '2026-2027',
            'starts_on' => '2026-08-01',
            'ends_on' => '2027-07-31',
        ], $actor->id);
        expect($c1->status)->toBe(SessionStatus::Planning);

        // DB unique constraint uq_acs_planning blocks raw insert
        expect(static fn () => DB::table('academic_sessions')->insert([
            'uuid' => (string) Str::ulid(),
            'organization_id' => $org->id,
            'institution_id' => $institution->id,
            'track' => 'national',
            'name' => '2027-2028-RAW',
            'starts_on' => '2027-04-01',
            'ends_on' => '2028-03-31',
            'status' => 'planning',
            'created_at' => now(),
            'updated_at' => now(),
        ]))->toThrow(QueryException::class);

        // DB check constraint ck_acs_dates blocks ends_on <= starts_on
        expect(static fn () => DB::table('academic_sessions')->insert([
            'uuid' => (string) Str::ulid(),
            'organization_id' => $org->id,
            'institution_id' => $institution->id,
            'track' => 'common',
            'name' => 'BAD-DATES',
            'starts_on' => '2027-04-01',
            'ends_on' => '2027-04-01',
            'status' => 'planning',
            'created_at' => now(),
            'updated_at' => now(),
        ]))->toThrow(QueryException::class);

        assertAudited('academic.session.created', $s1);
    });
});

it('enforces activation preconditions, common-vs-track rule, date locks, closing checks, and session-only period locks', function (): void {
    Carbon::setTestNow('2026-04-15 10:00:00');
    Event::fake([SessionActivated::class, SessionClosed::class]);

    $org = Organization::factory()->create();
    $actor = actingAsRole('org_owner', organization: $org);

    inTenant($org, static function () use ($actor): void {
        $inst1 = Institution::factory()->create(['type' => InstitutionType::School, 'curriculum' => InstitutionCurriculum::Dual]);
        $inst2 = Institution::factory()->create(['type' => InstitutionType::School, 'curriculum' => InstitutionCurriculum::National]);

        $branch1A = Branch::factory()->forInstitution($inst1)->create(['code' => 'I1-A']);
        $branch1B = Branch::factory()->forInstitution($inst1)->create(['code' => 'I1-B']);
        $branch2A = Branch::factory()->forInstitution($inst2)->create(['code' => 'I2-A']);

        $create = app(CreateSession::class);
        $activate = app(ActivateSession::class);
        $update = app(UpdateSession::class);
        $startClosing = app(StartClosingSession::class);
        $close = app(CloseSession::class);

        $nat2026 = $create->execute($inst1, [
            'track' => AcademicTrack::National,
            'name' => '2026-2027',
            'starts_on' => '2026-04-01',
            'ends_on' => '2026-06-30',
        ], $actor->id);

        // Default NullAcademicClassUsage refuses activation (no class yet)
        expect(fn () => $activate->execute($nat2026, $actor->id))
            ->toThrow(DomainRuleViolation::class);

        // Bind fake AcademicClassUsage returning true
        app()->instance(AcademicClassUsage::class, new class implements AcademicClassUsage
        {
            public function sessionHasClasses(AcademicSession $session): bool
            {
                return true;
            }

            public function levelUsedByActiveSession(EducationLevel $level): bool
            {
                return false;
            }
        });

        // Re-resolve ActivateSession with fake
        $activate = app(ActivateSession::class);

        // Future start date needs override + >=10-char reason
        $future = $create->execute($inst1, [
            'track' => AcademicTrack::Common,
            'name' => '2027-2028',
            'starts_on' => '2027-04-01',
            'ends_on' => '2028-03-31',
        ], $actor->id);
        expect(fn () => $activate->execute($future, $actor->id, false))
            ->toThrow(DomainRuleViolation::class);
        expect(fn () => $activate->execute($future, $actor->id, true, 'short'))
            ->toThrow(DomainRuleViolation::class);

        // Activate national 2026-2027
        $nat2026 = $activate->execute($nat2026, $actor->id);
        expect($nat2026->status)->toBe(SessionStatus::Active);
        Event::assertDispatched(SessionActivated::class);

        // Common session cannot activate while national is active in same institution
        expect(fn () => $activate->execute($future, $actor->id, true, 'Early override for testing'))
            ->toThrow(DomainRuleViolation::class);

        // Dates and name locked after activation
        expect(fn () => $update->execute($nat2026, ['starts_on' => '2026-04-05'], $actor->id))
            ->toThrow(DomainRuleViolation::class);
        expect(fn () => $update->execute($nat2026, ['name' => '2026-Renamed'], $actor->id))
            ->toThrow(DomainRuleViolation::class);

        // Cannot delete active session
        expect(fn () => app(DeleteSession::class)->execute($nat2026, $actor->id))
            ->toThrow(DomainRuleViolation::class);

        // Start closing requires a compatible successor (same track or common)
        $future->delete();
        expect(fn () => $startClosing->execute($nat2026, $actor->id))
            ->toThrow(DomainRuleViolation::class);

        $create->execute($inst1, [
            'track' => AcademicTrack::National,
            'name' => '2026-2027-NEXT',
            'starts_on' => '2026-07-01',
            'ends_on' => '2027-03-31',
        ], $actor->id);

        $nat2026 = $startClosing->execute($nat2026, $actor->id);
        expect($nat2026->status)->toBe(SessionStatus::Closing);

        // Register failing close check -> blocks close
        /** @var SessionCloseCheckRegistry $registry */
        $registry = app(SessionCloseCheckRegistry::class);
        $shouldPass = false;
        $registry->register(new class($shouldPass) implements SessionCloseCheck
        {
            public function __construct(public bool &$pass) {}

            public function key(): string
            {
                return 'fake_pending_results';
            }

            public function check(AcademicSession $session): SessionCloseCheckResult
            {
                return new SessionCloseCheckResult(
                    passed: $this->pass,
                    message: $this->pass ? 'All clear' : 'Final results not published yet',
                    link: null,
                    key: $this->key(),
                );
            }
        });

        expect(fn () => $close->execute($nat2026, $actor->id, 'Closing session at end of term'))
            ->toThrow(DomainRuleViolation::class);

        // Allow check to pass -> closes session & locks Apr/May/Jun ONLY on module "session" for inst1 branches
        $shouldPass = true;
        $nat2026 = $close->execute($nat2026, $actor->id, 'Closing session after all checks passed');
        expect($nat2026->status)->toBe(SessionStatus::Closed);
        Event::assertDispatched(SessionClosed::class);

        // 3 months (Apr, May, Jun) * 2 branches (branch1A, branch1B) = 6 session locks
        $locks = PeriodLock::query()->get();
        expect($locks)->toHaveCount(6);
        foreach ($locks as $lock) {
            expect($lock->module)->toBe(PeriodLockModule::Session)
                ->and([$branch1A->id, $branch1B->id])->toContain($lock->branch_id);
        }

        // Other institution's branch remains unlocked
        expect(PeriodLock::query()->where('branch_id', $branch2A->id)->count())->toBe(0);
        // Other modules remain unlocked
        expect(PeriodLock::query()->where('module', '!=', PeriodLockModule::Session->value)->count())->toBe(0);

        // Closed session is read-only
        expect(fn () => $update->execute($nat2026, ['name' => '2026-Edit'], $actor->id))
            ->toThrow(DomainRuleViolation::class);

        assertAudited('academic.session.activated', $nat2026);
        assertAudited('academic.session.closed', $nat2026);
    });
});

it('allows StartClosingSession across compatible common and track-specific successors in both directions', function (): void {
    Carbon::setTestNow('2026-04-15 10:00:00');
    $org = Organization::factory()->create();
    $actor = actingAsRole('org_owner', organization: $org);

    inTenant($org, static function () use ($actor): void {
        $inst = Institution::factory()->create([
            'type' => InstitutionType::School,
            'curriculum' => InstitutionCurriculum::Dual,
        ]);
        $create = app(CreateSession::class);
        $startClosing = app(StartClosingSession::class);

        // Direction 1: active common session accepts a planning national successor
        $commonActive = AcademicSession::factory()->create([
            'institution_id' => $inst->id,
            'track' => AcademicTrack::Common,
            'name' => '2026-COMMON',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'status' => SessionStatus::Active,
        ]);
        $natNext = $create->execute($inst, [
            'track' => AcademicTrack::National,
            'name' => '2027-NAT',
            'starts_on' => '2027-04-01',
            'ends_on' => '2028-03-31',
        ], $actor->id);
        $commonActive = $startClosing->execute($commonActive, $actor->id);
        expect($commonActive->status)->toBe(SessionStatus::Closing);

        // Also accepts a cambridge successor when moving from common
        $commonActive2 = AcademicSession::factory()->create([
            'institution_id' => $inst->id,
            'track' => AcademicTrack::Common,
            'name' => '2025-COMMON',
            'starts_on' => '2025-04-01',
            'ends_on' => '2026-03-31',
            'status' => SessionStatus::Active,
        ]);
        $natNext->delete();
        $camNext = $create->execute($inst, [
            'track' => AcademicTrack::Cambridge,
            'name' => '2027-CAM',
            'starts_on' => '2027-08-01',
            'ends_on' => '2028-07-31',
        ], $actor->id);
        $commonActive2 = $startClosing->execute($commonActive2, $actor->id);
        expect($commonActive2->status)->toBe(SessionStatus::Closing);

        // Mismatched non-common track: active national with ONLY a cambridge successor is refused
        $natActive = AcademicSession::factory()->create([
            'institution_id' => $inst->id,
            'track' => AcademicTrack::National,
            'name' => '2026-NAT-ACTIVE',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'status' => SessionStatus::Active,
        ]);
        expect(fn () => $startClosing->execute($natActive, $actor->id))
            ->toThrow(DomainRuleViolation::class);

        // Direction 2: active national session accepts a planning common successor
        $camNext->delete();
        $create->execute($inst, [
            'track' => AcademicTrack::Common,
            'name' => '2027-COMMON-NEXT',
            'starts_on' => '2027-04-01',
            'ends_on' => '2028-03-31',
        ], $actor->id);
        $natActive = $startClosing->execute($natActive, $actor->id);
        expect($natActive->status)->toBe(SessionStatus::Closing);
    });
});
