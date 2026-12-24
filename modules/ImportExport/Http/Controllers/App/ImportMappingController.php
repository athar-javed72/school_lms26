<?php

declare(strict_types=1);

namespace Modules\ImportExport\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Identity\Models\User;
use Modules\ImportExport\Actions\DeleteImportMapping;
use Modules\ImportExport\Actions\UpdateImportMapping;
use Modules\ImportExport\Http\Requests\App\UpdateImportMappingRequest;
use Modules\ImportExport\Models\ImportMapping;
use Modules\ImportExport\Services\ImportRegistry;

final class ImportMappingController extends Controller
{
    public function index(
        Request $request,
        ImportRegistry $registry,
        PermissionChecker $permissions,
    ): View {
        $this->authorize('viewAny', ImportMapping::class);

        $user = $request->user();
        abort_if($user === null, 403);

        $allowedKeys = array_map(
            static fn ($definition): string => $definition->key(),
            $registry->allowedFor($user, $permissions),
        );

        $mappings = ImportMapping::query()
            ->whereIn('import_type', $allowedKeys)
            ->orderBy('import_type')
            ->orderBy('name')
            ->paginate(25);

        return view('import_export::app.mappings.index', [
            'mappings' => $mappings,
            'registry' => $registry,
        ]);
    }

    public function update(
        UpdateImportMappingRequest $request,
        ImportMapping $mapping,
        UpdateImportMapping $action,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $action->execute($user, $mapping, (string) $request->validated('name'));

        return redirect()
            ->route('app.import_export.mappings.index')
            ->with('toast', __('import_export::screens.mappings.updated'));
    }

    public function destroy(
        Request $request,
        ImportMapping $mapping,
        DeleteImportMapping $action,
    ): RedirectResponse {
        $this->authorize('delete', $mapping);

        /** @var User $user */
        $user = $request->user();
        $action->execute($user, $mapping);

        return redirect()
            ->route('app.import_export.mappings.index')
            ->with('toast', __('import_export::screens.mappings.deleted'));
    }
}
