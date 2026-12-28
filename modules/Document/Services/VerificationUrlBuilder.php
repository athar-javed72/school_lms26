<?php

declare(strict_types=1);

namespace Modules\Document\Services;

use Modules\Core\Contracts\TenantHostResolver;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Models\Organization;

final class VerificationUrlBuilder
{
    public function __construct(
        private readonly TenantHostResolver $hostResolver,
    ) {}

    public function build(string $verificationCode, ?int $organizationId = null): string
    {
        return $this->baseUrl($organizationId).'/'.$verificationCode;
    }

    public function baseUrl(?int $organizationId = null): string
    {
        $prefix = '/'.trim((string) config('document.verify_path_prefix', '/verify'), '/');
        $orgId = $organizationId ?? Tenancy::current()->organizationId;

        $host = null;
        if ($orgId !== null) {
            $primaryHost = $this->hostResolver->primaryHost($orgId);
            if (is_string($primaryHost) && $primaryHost !== '') {
                $host = $primaryHost;
            } else {
                $slug = Organization::query()->whereKey($orgId)->value('slug');
                $rootDomain = trim((string) config('darsora.root_domain', 'darsora.app'));
                if (is_string($slug) && $slug !== '' && $rootDomain !== '') {
                    $host = "{$slug}.{$rootDomain}";
                }
            }
        }

        if ($host === null) {
            $base = rtrim((string) config('app.url', 'https://darsora.app'), '/');

            return "{$base}{$prefix}";
        }

        $scheme = parse_url((string) config('app.url', 'https://darsora.app'), PHP_URL_SCHEME);
        $resolvedScheme = is_string($scheme) && in_array($scheme, ['http', 'https'], true) ? $scheme : 'https';

        return "{$resolvedScheme}://{$host}{$prefix}";
    }
}
