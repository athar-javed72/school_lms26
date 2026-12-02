<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Actions\RevokeTrustedDevice;
use Modules\Identity\Http\Requests\App\DestroyAdminTrustedDeviceRequest;
use Modules\Identity\Http\Requests\App\IndexTrustedDeviceRequest;
use Modules\Identity\Models\TrustedDevice;

final class TrustedDeviceController extends Controller
{
    public function index(IndexTrustedDeviceRequest $request): View
    {
        $devices = TrustedDevice::query()
            ->with('user')
            ->whereNull('revoked_at')
            ->orderByDesc('last_used_at')
            ->paginate(25);

        return view('identity::app.trusted-devices.index', [
            'devices' => $devices,
        ]);
    }

    public function destroy(
        DestroyAdminTrustedDeviceRequest $request,
        TrustedDevice $trustedDevice,
        RevokeTrustedDevice $revokeTrustedDevice,
        AuditRecorder $auditRecorder,
    ): RedirectResponse {
        $reason = (string) $request->validated('reason');

        $revokeTrustedDevice->execute($trustedDevice, (int) $request->user()?->getAuthIdentifier());

        $auditRecorder->record(new AuditEntry(
            action: 'identity.trusted_device.revoked',
            module: 'identity',
            auditableType: 'trusted_device',
            auditableId: (int) $trustedDevice->id,
            auditableUuid: $trustedDevice->uuid,
            oldValues: null,
            newValues: [
                'revoked_at' => $trustedDevice->revoked_at?->format('Y-m-d H:i:s'),
            ],
            reason: $reason,
            metadata: [
                'organization_id' => Tenancy::current()->hasOrganization()
                    ? Tenancy::current()->requireOrganization()
                    : null,
                'user_id' => $trustedDevice->user_id,
            ],
        ));

        return back()->with('toast', __('identity::screens.trusted_devices.revoked'));
    }
}
