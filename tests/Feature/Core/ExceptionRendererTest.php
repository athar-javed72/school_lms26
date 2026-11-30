<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Exceptions\EditConflict;
use Modules\Core\Exceptions\IdempotencyKeyMismatch;
use Modules\Core\Exceptions\MissingTenantContext;
use Modules\Core\Exceptions\ModuleNotEnabled;
use Modules\Core\Exceptions\PeriodLocked;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

beforeEach(function (): void {
    Route::middleware('web')->group(function (): void {
        Route::get('/_test/exceptions/validation', function (): void {
            $validator = Validator::make(['name' => ''], ['name' => 'required']);
            throw new ValidationException($validator);
        });

        Route::post('/_test/exceptions/validation-sensitive', function (): void {
            $validator = Validator::make(['password' => 'secret123', 'cnic' => '3520212345673', 'email' => ''], ['email' => 'required']);
            throw new ValidationException($validator);
        });

        Route::get('/_test/exceptions/domain', function (): void {
            throw new DomainRuleViolation('fee.voucher_not_payable', 'core::errors.edit_conflict');
        });

        Route::get('/_test/exceptions/model-not-found', function (): void {
            throw new ModelNotFoundException('SecretModel #42 not found');
        });

        Route::get('/_test/exceptions/module-disabled', function (): void {
            throw new ModuleNotEnabled('library');
        });

        Route::get('/_test/exceptions/forbidden', function (): void {
            throw new AuthorizationException('Not allowed');
        });

        Route::get('/_test/exceptions/edit-conflict', function (): void {
            throw new EditConflict;
        });

        Route::get('/_test/exceptions/precondition-required', function (): void {
            throw new HttpException(428, 'Missing If-Match');
        });

        Route::get('/_test/exceptions/period-locked', function (): void {
            throw new PeriodLocked('Nov 2026');
        });

        Route::get('/_test/exceptions/idempotency', function (): void {
            throw new IdempotencyKeyMismatch;
        });

        Route::get('/_test/exceptions/rate-limit', function (): void {
            throw new TooManyRequestsHttpException(60, 'Slow down');
        });

        Route::get('/_test/exceptions/missing-tenant', function (): void {
            throw new MissingTenantContext('Sensitive tenant leak check');
        });

        Route::get('/_test/exceptions/server-error', function (): void {
            throw new RuntimeException('SQLSTATE[HY000] sensitive record 99999');
        });
    });

    Route::get('/api/v1/_test/edit-conflict', function (): void {
        throw new EditConflict;
    });
});

it('renders every mapped exception as the D08 8.4 JSON envelope', function (): void {
    $this->getJson('/_test/exceptions/validation')
        ->assertStatus(422)
        ->assertJsonStructure(['message', 'errors' => ['name'], 'code', 'correlation_id'])
        ->assertJsonPath('code', 'core.validation_failed');

    $this->getJson('/_test/exceptions/domain')
        ->assertStatus(422)
        ->assertJsonPath('code', 'fee.voucher_not_payable')
        ->assertJsonStructure(['message', 'errors', 'code', 'correlation_id']);

    $this->getJson('/_test/exceptions/model-not-found')
        ->assertStatus(404)
        ->assertJsonPath('code', 'core.not_found');

    $this->getJson('/_test/exceptions/module-disabled')
        ->assertStatus(404)
        ->assertJsonPath('code', 'core.not_found');

    $this->getJson('/_test/exceptions/forbidden')
        ->assertStatus(403)
        ->assertJsonPath('code', 'core.forbidden');

    $this->getJson('/_test/exceptions/edit-conflict')
        ->assertStatus(409)
        ->assertJsonPath('code', 'core.edit_conflict');

    $this->getJson('/api/v1/_test/edit-conflict')
        ->assertStatus(412)
        ->assertJsonPath('code', 'core.edit_conflict');

    $this->getJson('/_test/exceptions/precondition-required')
        ->assertStatus(428)
        ->assertJsonPath('code', 'core.precondition_required');

    $this->getJson('/_test/exceptions/period-locked')
        ->assertStatus(423)
        ->assertJsonPath('code', 'core.period_locked');

    $this->getJson('/_test/exceptions/idempotency')
        ->assertStatus(422)
        ->assertJsonPath('code', 'core.idempotency_key_mismatch');

    $this->getJson('/_test/exceptions/rate-limit')
        ->assertStatus(429)
        ->assertHeader('Retry-After', '60')
        ->assertJsonPath('code', 'core.rate_limited');

    $missingTenantResponse = $this->getJson('/_test/exceptions/missing-tenant')
        ->assertStatus(500)
        ->assertJsonPath('code', 'core.server_error')
        ->assertJsonStructure(['message', 'errors', 'code', 'correlation_id']);
    expect($missingTenantResponse->getContent())->not->toContain('Sensitive tenant leak check');

    $serverErrorResponse = $this->getJson('/_test/exceptions/server-error')
        ->assertStatus(500)
        ->assertJsonPath('code', 'core.server_error')
        ->assertJsonStructure(['message', 'errors', 'code', 'correlation_id']);
    expect($serverErrorResponse->getContent())->not->toContain('99999');
});

it('renders mapped exceptions for web requests without leaking record data or sensitive inputs', function (): void {
    $this->from('/form')->get('/_test/exceptions/validation')
        ->assertRedirect('/form')
        ->assertSessionHasErrors('name');

    $this->from('/form')->post('/_test/exceptions/validation-sensitive', [
        'password' => 'secret123',
        'cnic' => '3520212345673',
        'email' => '',
    ])
        ->assertRedirect('/form')
        ->assertSessionHasErrors('email')
        ->assertSessionMissing('_old_input.password')
        ->assertSessionMissing('_old_input.cnic');

    $this->from('/form')->get('/_test/exceptions/domain')
        ->assertRedirect('/form')
        ->assertSessionHas('error_code', 'fee.voucher_not_payable');

    $this->from('/form')->get('/_test/exceptions/period-locked')
        ->assertRedirect('/form')
        ->assertSessionHas('error_code', 'core.period_locked');

    $this->from('/form')->get('/_test/exceptions/idempotency')
        ->assertRedirect('/form')
        ->assertSessionHas('error_code', 'core.idempotency_key_mismatch');

    $this->get('/_test/exceptions/model-not-found')
        ->assertStatus(404)
        ->assertDontSee('SecretModel');

    $this->get('/_test/exceptions/module-disabled')
        ->assertStatus(404)
        ->assertDontSee('library');

    $this->get('/_test/exceptions/forbidden')
        ->assertStatus(403);

    $this->get('/_test/exceptions/edit-conflict')
        ->assertStatus(409);

    $this->get('/_test/exceptions/rate-limit')
        ->assertStatus(429)
        ->assertHeader('Retry-After', '60');

    $this->get('/_test/exceptions/missing-tenant')
        ->assertStatus(500)
        ->assertSee('Correlation ID:')
        ->assertDontSee('Sensitive tenant leak check');

    $this->get('/_test/exceptions/server-error')
        ->assertStatus(500)
        ->assertSee('Correlation ID:')
        ->assertDontSee('SQLSTATE')
        ->assertDontSee('99999');
});
