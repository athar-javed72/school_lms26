<?php

declare(strict_types=1);
use Illuminate\Http\Request;
use Modules\Academic\Contracts\SessionCloseCheck;
use Modules\Academic\Contracts\SessionCloseCheckRegistry;
use Modules\Academic\Data\SessionCloseCheckResult;
use Modules\Academic\Models\AcademicSession;

/**
 * Local-only PHP built-in server router used exclusively by tools/capture-p032.mjs
 * so SCR-ACD-005 can be captured with a failing registered SessionCloseCheck without
 * adding any fake check code to production modules.
 */
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$publicPath = __DIR__.'/../public';

if ($uri !== '/' && file_exists($publicPath.$uri) && is_file($publicPath.$uri)) {
    return false;
}

define('LARAVEL_START', microtime(true));

require __DIR__.'/../vendor/autoload.php';

$app = require_once __DIR__.'/../bootstrap/app.php';

$app->booted(static function () use ($app): void {
    if ($app->environment('production')) {
        http_response_code(500);
        echo 'Refusing to run local capture router in production.';
        exit(1);
    }

    if (getenv('P032_FAKE_FAILING_CLOSE_CHECK') === '1') {
        $registry = $app->make(SessionCloseCheckRegistry::class);
        $registry->register(new class implements SessionCloseCheck
        {
            public function key(): string
            {
                return 'p032_demo_pending_enrollments';
            }

            public function check(AcademicSession $session): SessionCloseCheckResult
            {
                $locale = app()->getLocale();
                $message = $locale === 'ur'
                    ? 'زیر التواء طلبہ کے اندراجات باقی ہیں (مثال جانچ)'
                    : 'Active enrollments still remain in this session (demo check)';

                return new SessionCloseCheckResult(
                    passed: false,
                    message: $message,
                    link: route('app.academic.classes.index', ['session' => $session->uuid], false),
                    key: 'p032_demo_pending_enrollments',
                );
            }
        });
    }
});

$app->handleRequest(Request::capture());
