<?php

declare(strict_types=1);

namespace Modules\Audit\Providers;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Modules\Audit\Listeners\RecordAuthenticationEvent;
use Modules\Audit\Masking\ValueMasker;
use Modules\Audit\Models\AuditLog;
use Modules\Audit\Models\LoginEvent;
use Modules\Audit\Services\AuditWriter;
use Modules\Audit\Services\LoginEventRecorder;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Contracts\Audit\LoginEventRecorder as LoginEventRecorderContract;
use Modules\Core\Support\ModuleServiceProvider;

final class AuditServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'audit';

    public function register(): void
    {
        $this->app->singleton(ValueMasker::class);
        $this->app->singleton(AuditRecorder::class, AuditWriter::class);
        $this->app->singleton(LoginEventRecorderContract::class, LoginEventRecorder::class);
    }

    protected function routeFiles(): array
    {
        return [];
    }

    protected function listeners(): array
    {
        return [
            Login::class => [RecordAuthenticationEvent::class],
            Logout::class => [RecordAuthenticationEvent::class],
            Failed::class => [RecordAuthenticationEvent::class],
            PasswordReset::class => [RecordAuthenticationEvent::class],
            Lockout::class => [RecordAuthenticationEvent::class],
        ];
    }

    protected function morphMap(): array
    {
        return [
            'audit_log' => AuditLog::class,
            'login_event' => LoginEvent::class,
        ];
    }
}
