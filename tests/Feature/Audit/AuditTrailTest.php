<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Audit\Models\AuditLog;
use Modules\Core\Concerns\Auditable;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Support\CorrelationId;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;
use Tests\Support\TwoTenantFixture;

it('records created, updated, and deleted audit entries with changed fields only, excluding secrets and masking sensitive values', function (): void {
    $fixture = TwoTenantFixture::create();

    $actor = User::factory()->inOrganization($fixture->orgA)->create();
    $impersonator = User::factory()->platformUser()->create();

    $request = Request::create('/app/identity/users', 'POST', [], [], [], [
        'REMOTE_ADDR' => '192.168.10.25',
        'HTTP_USER_AGENT' => str_repeat('DarsoraBrowser/', 50),
    ]);
    app()->instance('request', $request);

    $correlationId = CorrelationId::resolve($request);

    inBranch($fixture->orgA, $fixture->tenantA['branch1'], static function () use ($actor, $impersonator, $fixture, $correlationId): void {
        $context = Tenancy::current();
        $context->userId = $actor->id;
        $context->impersonatorId = $impersonator->id;
        $context->correlationId = $correlationId;

        $target = User::factory()->inOrganization($fixture->orgA)->create([
            'name' => 'Amina Bibi',
            'locale' => 'en',
            'password' => 'VerySecretPassword123!',
            'remember_token' => 'secret_remember_token',
            'two_factor_secret' => 'TOTP_SECRET_VALUE',
            'two_factor_recovery_codes' => 'RECOVERY_CODE_1',
        ]);

        $createdLog = assertAudited('identity.user.created', $target);
        expect($createdLog->organization_id)->toBe($fixture->orgA->id)
            ->and($createdLog->branch_id)->toBe($fixture->tenantA['branch1']->id)
            ->and($createdLog->user_id)->toBe($actor->id)
            ->and($createdLog->impersonator_user_id)->toBe($impersonator->id)
            ->and($createdLog->correlation_id)->toBe($correlationId)
            ->and($createdLog->ip_address)->toBe('192.168.10.25')
            ->and(strlen((string) $createdLog->user_agent))->toBe(500)
            ->and($createdLog->old_values)->toBeNull()
            ->and($createdLog->new_values)->toHaveKey('name', 'Amina Bibi')
            ->and($createdLog->new_values)->not->toHaveKey('password')
            ->and($createdLog->new_values)->not->toHaveKey('remember_token')
            ->and($createdLog->new_values)->not->toHaveKey('two_factor_secret')
            ->and($createdLog->new_values)->not->toHaveKey('two_factor_recovery_codes');

        $target->name = 'Amina Khan';
        $target->password = 'AnotherSecretPassword456!';
        $target->save();

        $updatedLog = assertAudited('identity.user.updated', $target);
        expect($updatedLog->old_values)->toBe(['name' => 'Amina Bibi'])
            ->and($updatedLog->new_values)->toBe(['name' => 'Amina Khan'])
            ->and($updatedLog->new_values)->not->toHaveKey('password');

        $target->delete();

        $deletedLog = assertAudited('identity.user.deleted', $target);
        expect($deletedLog->old_values)->toHaveKey('name', 'Amina Khan')
            ->and($deletedLog->old_values)->not->toHaveKey('password')
            ->and($deletedLog->new_values)->toBeNull();
    });
});

it('masks $auditMasked fields and all D12 restricted field classes as *** in audit logs', function (): void {
    $fixture = TwoTenantFixture::create();

    $recordClass = new class extends Model
    {
        use Auditable;

        protected $table = 'users';

        protected string $auditModule = 'hr';

        protected string $auditResource = 'employee_profile';

        /** @var list<string> */
        protected array $auditMasked = ['custom_confidential_note'];

        /** @var list<string> */
        protected array $auditExcluded = ['password'];
    };

    Relation::morphMap(['test_audit_subject' => $recordClass::class]);

    inTenant($fixture->orgA, static function () use ($fixture): void {
        app(AuditRecorder::class)->record(new AuditEntry(
            action: 'hr.employee.updated',
            module: 'hr',
            auditableType: 'test_audit_subject',
            auditableId: 99,
            auditableUuid: '01JF1234567890ABCDEFGHJKLM',
            oldValues: [
                'name' => 'Bilal Ahmed',
                'cnic_encrypted' => 'eyJpdiI6Im9sZCJ9',
                'cnic_lookup_hash' => str_repeat('a', 64),
                'b_form' => '35202-1234567-1',
                'iban' => 'PK36SCBL0000001123456702',
                'bank_account_number' => '0011223344',
                'basic_salary' => '85000.00',
                'allowances' => ['housing' => 15000],
                'health_notes' => 'Asthma inhaler prescribed',
                'counseling_notes' => 'Confidential session summary',
                'custody_restriction_details' => 'Court order #421',
                'custom_confidential_note' => 'Old private remark',
                'cnic_last4' => '4561',
            ],
            newValues: [
                'name' => 'Bilal Ahmed',
                'cnic_encrypted' => 'eyJpdiI6Im5ldyJ9',
                'cnic_lookup_hash' => str_repeat('b', 64),
                'b_form' => '35202-7654321-9',
                'iban' => 'PK99HABB0000009988776655',
                'bank_account_number' => '9988776655',
                'basic_salary' => '95000.00',
                'allowances' => ['housing' => 20000],
                'health_notes' => 'Updated prescription',
                'counseling_notes' => 'Follow-up completed',
                'custody_restriction_details' => 'Updated court order #500',
                'custom_confidential_note' => 'New private remark',
                'cnic_last4' => '4329',
            ],
            reason: 'Annual increment and profile update',
            metadata: [
                'organization_id' => $fixture->orgA->id,
                'masked_fields' => ['custom_confidential_note'],
            ],
        ));
    });

    /** @var AuditLog|null $log */
    $log = AuditLog::query()->where('action', 'hr.employee.updated')->first();

    expect($log)->not->toBeNull()
        ->and($log->reason)->toBe('Annual increment and profile update')
        ->and($log->new_values)->toHaveCount(13)
        ->and($log->new_values)->toMatchArray([
            'name' => 'Bilal Ahmed',
            'cnic_encrypted' => '***',
            'cnic_lookup_hash' => '***',
            'b_form' => '***',
            'iban' => '***',
            'bank_account_number' => '***',
            'basic_salary' => '***',
            'allowances' => '***',
            'health_notes' => '***',
            'counseling_notes' => '***',
            'custody_restriction_details' => '***',
            'custom_confidential_note' => '***',
            'cnic_last4' => '4329',
        ])
        ->and($log->old_values['basic_salary'])->toBe('***')
        ->and($log->old_values['counseling_notes'])->toBe('***');
});

it('audits Tenancy::bypass() into audit_logs and enforces append-only on AuditLog model', function (): void {
    $fixture = TwoTenantFixture::create();

    inTenant($fixture->orgA, static function (): void {
        Tenancy::bypass(static fn (): bool => true, 'Support investigation for ticket #101');
    });

    $bypassLog = assertAudited('core.tenancy.bypassed', reason: 'Support investigation for ticket #101');
    expect($bypassLog->module)->toBe('core')
        ->and($bypassLog->organization_id)->toBe($fixture->orgA->id);

    expect(static fn () => $bypassLog->update(['reason' => 'Tampered']))
        ->toThrow(DomainRuleViolation::class);

    expect(static fn () => $bypassLog->delete())
        ->toThrow(DomainRuleViolation::class);
});

it('masks fields declared in model $auditMasked via Auditable trait directly on create and update', function (): void {
    $fixture = TwoTenantFixture::create();

    $maskedUserModel = new class extends Model
    {
        use Auditable;

        protected $table = 'users';

        protected string $auditModule = 'identity';

        protected string $auditResource = 'masked_user';

        /** @var list<string> */
        protected array $auditMasked = ['name_ur'];

        /** @var list<string> */
        protected array $auditExcluded = ['password'];

        /** @var list<string> */
        protected $fillable = ['organization_id', 'uuid', 'name', 'name_ur', 'password', 'status', 'locale'];
    };

    Relation::morphMap(['masked_user' => $maskedUserModel::class]);

    inTenant($fixture->orgA, static function () use ($fixture, $maskedUserModel): void {
        $record = $maskedUserModel::create([
            'organization_id' => $fixture->orgA->id,
            'uuid' => (string) Str::ulid(),
            'name' => 'Sara Tariq',
            'name_ur' => 'سارہ طارق',
            'password' => bcrypt('Secret123!'),
            'status' => 'active',
            'locale' => 'ur',
        ]);

        $created = assertAudited('identity.masked_user.created', $record);
        expect($created->new_values['name_ur'])->toBe('***')
            ->and($created->new_values['name'])->toBe('Sara Tariq')
            ->and($created->new_values)->not->toHaveKey('password');

        $record->update(['name_ur' => 'سارہ خان']);
        $updated = assertAudited('identity.masked_user.updated', $record);
        expect($updated->old_values['name_ur'])->toBe('***')
            ->and($updated->new_values['name_ur'])->toBe('***');
    });
});
