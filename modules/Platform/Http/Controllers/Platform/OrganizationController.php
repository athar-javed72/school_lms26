<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers\Platform;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Identity\Models\User;
use Modules\Organization\Enums\OrganizationStatus;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Organization;
use Modules\Platform\Actions\ChangeOrganizationSlug;
use Modules\Platform\Actions\ChangeTenantState;
use Modules\Platform\Actions\ProvisionOrganization;
use Modules\Platform\Http\Controllers\Controller;
use Modules\Platform\Models\OrganizationDomain;
use Modules\Platform\Models\OrganizationModule;
use Modules\Platform\Models\OrganizationSubscription;
use Modules\Platform\Models\Plan;
use Modules\Platform\Models\SupportAccessGrant;
use Modules\Platform\Models\UsageCounter;
use Modules\Platform\Services\SlugRules;

final class OrganizationController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('platform.organization.view');

        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');

        $organizations = Organization::query()
            ->when($search !== '', static function ($query) use ($search): void {
                $query->where(static function ($inner) use ($search): void {
                    $inner->where('display_name', 'like', '%'.$search.'%')
                        ->orWhere('slug', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%');
                });
            })
            ->when($status !== '', static fn ($query) => $query->where('status', $status))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $counts = [];
        foreach ($organizations as $organization) {
            $counts[$organization->id] = [
                'branches' => Branch::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->count(),
                'users' => User::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->count(),
            ];
        }

        return view('platform::platform.organizations.index', [
            'organizations' => $organizations,
            'counts' => $counts,
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function show(Organization $organization): View
    {
        Gate::authorize('platform.organization.view');

        return view('platform::platform.organizations.show', [
            'organization' => $organization,
            'domains' => OrganizationDomain::query()->where('organization_id', $organization->id)->orderByDesc('is_primary')->get(),
            'subscription' => OrganizationSubscription::query()->where('organization_id', $organization->id)->latest('id')->first(),
            'plans' => Plan::query()->orderBy('name')->get(),
            'modules' => OrganizationModule::query()->where('organization_id', $organization->id)->get(),
            'usageCount' => UsageCounter::query()->where('organization_id', $organization->id)->count(),
            'grants' => SupportAccessGrant::query()->where('organization_id', $organization->id)->latest('id')->limit(10)->get(),
            'branchCount' => Branch::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->count(),
            'institutionCount' => Institution::query()->withoutGlobalScopes()->where('organization_id', $organization->id)->count(),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('platform.organization.create');

        $step = (string) $request->query('step', 'organization');
        $allowed = ['organization', 'owner', 'slug', 'plan', 'modules', 'review'];
        if (! in_array($step, $allowed, true)) {
            $step = 'organization';
        }

        $draft = $this->provisionDraft($request);

        return view('platform::platform.organizations.create', [
            'step' => $step,
            'draft' => $draft,
            'plans' => Plan::query()->where('is_active', true)->orderBy('name')->get(),
            'modules' => $this->standardModules(),
        ]);
    }

    public function draft(Request $request): RedirectResponse
    {
        Gate::authorize('platform.organization.create');

        $step = (string) $request->input('step', 'organization');
        $draft = $this->provisionDraft($request);

        $result = match ($step) {
            'organization' => $this->captureOrganization($request, $draft),
            'owner' => $this->captureOwner($request, $draft),
            'slug' => $this->captureSlug($request, $draft),
            'plan' => $this->capturePlan($request, $draft),
            'modules' => $this->captureModules($request, $draft),
            default => ['next' => 'organization', 'draft' => $draft],
        };

        $request->session()->put('platform.provision', $result['draft']);
        $next = $result['next'];

        return redirect()->route('platform.platform.organizations.create', ['step' => $next]);
    }

    public function store(Request $request, ProvisionOrganization $action): RedirectResponse
    {
        Gate::authorize('platform.organization.create');

        $draft = $this->provisionDraft($request);
        $status = OrganizationStatus::tryFrom((string) ($draft['status'] ?? 'trial')) ?? OrganizationStatus::Trial;

        /** @var list<array{module_key: string, is_enabled: bool, ends_on?: string|null, reason?: string|null}> $overrides */
        $overrides = is_array($draft['module_overrides'] ?? null) ? $draft['module_overrides'] : [];

        $organization = $action->execute(
            actorId: $this->actorId(),
            legalName: (string) ($draft['legal_name'] ?? ''),
            displayName: (string) ($draft['display_name'] ?? ''),
            displayNameUr: $this->nullableString($draft['display_name_ur'] ?? null),
            status: $status,
            timezone: (string) ($draft['timezone'] ?? 'Asia/Karachi'),
            currency: (string) ($draft['currency'] ?? 'PKR'),
            defaultLocale: (string) ($draft['default_locale'] ?? 'en'),
            fiscalYearStartMonth: (int) ($draft['fiscal_year_start_month'] ?? 7),
            address: $this->nullableString($draft['address'] ?? null),
            city: $this->nullableString($draft['city'] ?? null),
            phone: $this->nullableString($draft['phone'] ?? null),
            email: $this->nullableString($draft['email'] ?? null),
            ntn: $this->nullableString($draft['ntn'] ?? null),
            ownerName: (string) ($draft['owner_name'] ?? ''),
            ownerNameUr: $this->nullableString($draft['owner_name_ur'] ?? null),
            ownerEmail: $this->nullableString($draft['owner_email'] ?? null),
            ownerMobile: $this->nullableString($draft['owner_mobile'] ?? null),
            ownerLocale: (string) ($draft['owner_locale'] ?? 'en'),
            slug: (string) ($draft['slug'] ?? ''),
            planId: (int) ($draft['plan_id'] ?? 0),
            moduleOverrides: $overrides,
        );

        $request->session()->forget('platform.provision');

        return redirect()
            ->route('platform.platform.organizations.show', $organization)
            ->with('toast', __('platform::screens.organizations.provisioned'));
    }

    public function slug(Request $request, SlugRules $slugs): JsonResponse
    {
        Gate::authorize('platform.organization.create');

        $slug = $slugs->normalize((string) $request->query('slug', ''));
        $error = $slugs->error($slug);

        return response()->json([
            'slug' => $slug,
            'available' => $error === null,
            'domain' => $error === null ? $slugs->domainFor($slug) : null,
            'message' => $error === null ? null : __('platform::errors.'.$this->slugKey($error)),
        ]);
    }

    public function state(Organization $organization): View
    {
        Gate::authorize('platform.organization.manage');

        return view('platform::platform.organizations.state', [
            'organization' => $organization,
        ]);
    }

    public function updateState(Request $request, Organization $organization, ChangeTenantState $action): RedirectResponse
    {
        Gate::authorize('platform.organization.manage');

        $data = $request->validate([
            'status' => ['required', 'in:trial,active,suspended,archived'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'confirmation' => ['required', 'in:'.$organization->slug],
        ]);

        $status = OrganizationStatus::from($data['status']);
        $action->execute($organization, $status, $data['reason']);

        return redirect()
            ->route('platform.platform.organizations.show', $organization)
            ->with('toast', __('platform::screens.organizations.state_changed'));
    }

    public function domains(Organization $organization): View
    {
        Gate::authorize('platform.organization.manage');

        return view('platform::platform.organizations.domains', [
            'organization' => $organization,
            'domains' => OrganizationDomain::query()->where('organization_id', $organization->id)->orderByDesc('is_primary')->get(),
        ]);
    }

    public function updateSlug(Request $request, Organization $organization, ChangeOrganizationSlug $action): RedirectResponse
    {
        Gate::authorize('platform.organization.manage');

        $data = $request->validate([
            'slug' => ['required', 'string', 'min:3', 'max:40'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $action->execute($organization, $data['slug'], $data['reason']);

        return redirect()
            ->route('platform.platform.organization_domains.index', $organization)
            ->with('toast', __('platform::screens.domains.updated'));
    }

    /**
     * @return array<string, mixed>
     */
    private function provisionDraft(Request $request): array
    {
        $stored = $request->session()->get('platform.provision', []);
        if (! is_array($stored)) {
            return [];
        }

        $draft = [];
        foreach ($stored as $key => $value) {
            if (is_string($key)) {
                $draft[$key] = $value;
            }
        }

        return $draft;
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array{next: string, draft: array<string, mixed>}
     */
    private function captureOrganization(Request $request, array $draft): array
    {
        $data = $request->validate([
            'legal_name' => ['required', 'string', 'max:200'],
            'display_name' => ['required', 'string', 'max:200'],
            'display_name_ur' => ['nullable', 'string', 'max:200'],
            'status' => ['required', 'in:trial,active'],
            'timezone' => ['required', 'string', 'max:64'],
            'currency' => ['required', 'string', 'size:3'],
            'default_locale' => ['required', 'in:en,ur'],
            'fiscal_year_start_month' => ['required', 'integer', 'between:1,12'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'ntn' => ['nullable', 'string', 'max:30'],
        ]);

        return ['next' => 'owner', 'draft' => $this->mergeDraft($draft, $data)];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array{next: string, draft: array<string, mixed>}
     */
    private function captureOwner(Request $request, array $draft): array
    {
        $data = $request->validate([
            'owner_name' => ['required', 'string', 'max:200'],
            'owner_name_ur' => ['nullable', 'string', 'max:200'],
            'owner_email' => ['nullable', 'email', 'max:255'],
            'owner_mobile' => ['nullable', 'string', 'max:30'],
            'owner_locale' => ['required', 'in:en,ur'],
        ]);

        if (($data['owner_email'] ?? null) === null && ($data['owner_mobile'] ?? null) === null) {
            throw ValidationException::withMessages([
                'owner_email' => __('platform::errors.owner_contact_required'),
            ]);
        }

        return ['next' => 'slug', 'draft' => $this->mergeDraft($draft, $data)];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array{next: string, draft: array<string, mixed>}
     */
    private function captureSlug(Request $request, array $draft): array
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'min:3', 'max:40'],
        ]);

        return ['next' => 'plan', 'draft' => $this->mergeDraft($draft, $data)];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array{next: string, draft: array<string, mixed>}
     */
    private function capturePlan(Request $request, array $draft): array
    {
        $data = $request->validate([
            'plan_id' => ['required', 'integer'],
        ]);
        if (! Plan::query()->whereKey($data['plan_id'])->exists()) {
            throw ValidationException::withMessages([
                'plan_id' => __('platform::errors.plan_not_found'),
            ]);
        }
        $draft['plan_id'] = (int) $data['plan_id'];

        return ['next' => 'modules', 'draft' => $draft];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array{next: string, draft: array<string, mixed>}
     */
    private function captureModules(Request $request, array $draft): array
    {
        $data = $request->validate([
            'modules' => ['nullable', 'array'],
            'modules.*' => ['string', 'max:40'],
        ]);

        $overrides = [];
        foreach ($data['modules'] ?? [] as $key) {
            if (is_string($key) && $key !== '') {
                $overrides[] = [
                    'module_key' => $key,
                    'is_enabled' => true,
                    'reason' => 'Provisioned with the organization',
                ];
            }
        }
        $draft['module_overrides'] = $overrides;

        return ['next' => 'review', 'draft' => $draft];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @param  array<mixed>  $data
     * @return array<string, mixed>
     */
    private function mergeDraft(array $draft, array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key)) {
                $draft[$key] = $value;
            }
        }

        return $draft;
    }

    /**
     * @return list<string>
     */
    private function standardModules(): array
    {
        /** @var array<string, array{tier?: string}> $manifest */
        $manifest = config('modules', []);
        $keys = [];
        foreach ($manifest as $key => $meta) {
            if (($meta['tier'] ?? null) === 'standard') {
                $keys[] = $key;
            }
        }
        sort($keys);

        return $keys;
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function slugKey(string $error): string
    {
        return match ($error) {
            'platform.slug_reserved' => 'slug_reserved',
            'platform.slug_taken' => 'slug_taken',
            default => 'slug_invalid',
        };
    }
}
